<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\FoundLead;
use App\Models\Lead;
use App\Models\LeadSearch;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lead Finder: finds businesses on Google Maps (Places API) by business type, keyword, state and city, up to a
 * daily limit (at most 200 new businesses a day). A search is a list of queries, run one at a time by the page
 * so a long search never times out; found businesses can then be added to Leads.
 */
class LeadFinder
{
    public const HARD_LIMIT = 200;

    /** More queries than this in one search is too broad: pick fewer cities or keywords. */
    public const MAX_QUERIES = 60;

    /** What to search Google for, per type of buyer (Lead::INDUSTRIES). */
    public const SEARCH_TERMS = [
        'pharma' => ['pharmaceutical manufacturer', 'pharma company', 'ayurvedic medicine manufacturer'],
        'cosmetics' => ['cosmetics manufacturer', 'personal care products manufacturer', 'hair oil manufacturer'],
        'food_beverage' => ['food products manufacturer', 'beverage manufacturer', 'sauce and pickle manufacturer'],
        'edible_oil' => ['edible oil manufacturer', 'oil mill'],
        'water' => ['packaged drinking water plant', 'mineral water plant'],
        'agro' => ['pesticide manufacturer', 'agro chemical company', 'fertilizer manufacturer'],
        'homecare' => ['detergent manufacturer', 'cleaning products manufacturer', 'phenyl and floor cleaner manufacturer'],
        'lubricants' => ['lubricant oil manufacturer', 'chemical manufacturer'],
        'other' => [],
    ];

    public static function dailyLimit(): int
    {
        return min(self::HARD_LIMIT, max(1, (int) (config('services.google_places.daily_limit') ?: self::HARD_LIMIT)));
    }

    public static function foundToday(): int
    {
        return FoundLead::foundToday()->count();
    }

    public static function remainingToday(): int
    {
        return max(0, static::dailyLimit() - static::foundToday());
    }

    /** Every "keyword in city, state" to run, each with the business type it is for. */
    public static function plan(array $types, array $keywords, string $state, array $cities): array
    {
        $terms = [];
        foreach ($types as $type) {
            foreach (self::SEARCH_TERMS[$type] ?? [] as $term) {
                $terms[mb_strtolower($term)] = ['term' => $term, 'type' => $type];
            }
        }
        foreach ($keywords as $keyword) {
            // A keyword picked with one business type is searched as that type.
            $terms[mb_strtolower($keyword)] ??= ['term' => $keyword, 'type' => count($types) === 1 ? $types[0] : null];
        }

        $queries = [];
        foreach ($cities as $city) {
            foreach ($terms as $t) {
                $queries[] = ['text' => "{$t['term']} in {$city}, {$state}", 'term' => $t['term'], 'type' => $t['type'], 'city' => $city];
            }
        }

        return $queries;
    }

    public static function start(array $types, array $keywords, string $state, array $cities, User $by): LeadSearch
    {
        if (! GooglePlaces::configured()) {
            throw new DomainException('Google Places is not set up yet. Ask the Super Admin to add the API key in Administration → Settings → Google Places.');
        }
        if (static::remainingToday() <= 0) {
            throw new DomainException('Today\'s limit of '.static::dailyLimit().' leads is used up. Lead Finder can search again tomorrow.');
        }

        $queries = static::plan($types, $keywords, $state, $cities);
        if (! $queries) {
            throw new DomainException('Pick at least one business type with search words, or type a keyword.');
        }
        if (count($queries) > self::MAX_QUERIES) {
            throw new DomainException('That is '.count($queries).' searches ('.count($cities).' cities × '.(count($queries) / max(1, count($cities))).' keywords). Pick fewer cities or keywords — at most '.self::MAX_QUERIES.' at once.');
        }

        $search = new LeadSearch(['business_types' => array_values($types), 'keywords' => array_values($keywords), 'state' => $state, 'cities' => array_values($cities), 'queries' => $queries]);
        $search->status = 'running';
        $search->created_by = $by->id;
        $search->save();

        return $search;
    }

    /** Runs the next page of the next query. Called again and again by the page until the search is no longer running. */
    public static function step(LeadSearch $search): LeadSearch
    {
        return Cache::lock('lead-finder-step', 60)->block(30, function () use ($search) {
            $search->refresh();
            if (! $search->isRunning()) {
                return $search;
            }

            $remaining = static::remainingToday();
            if ($remaining <= 0) {
                $search->forceFill(['status' => 'limit'])->save();

                return $search;
            }

            $query = $search->queries[$search->next_query] ?? null;
            if (! $query) {
                $search->forceFill(['status' => 'done'])->save();

                return $search;
            }

            try {
                $result = GooglePlaces::search($query['text'], $search->page_token);
            } catch (Throwable $e) {
                $search->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)])->save();

                return $search;
            }

            DB::transaction(function () use ($search, $query, $result, &$remaining) {
                $known = FoundLead::whereIn('place_id', array_column($result['places'], 'place_id'))->pluck('place_id')->flip();
                foreach ($result['places'] as $place) {
                    if (($place['business_status'] ?? null) === 'CLOSED_PERMANENTLY') {
                        continue;
                    }
                    // Google can return places just outside the state searched; keep only those in it.
                    if ($place['state'] && ! static::sameState($place['state'], $search->state)) {
                        continue;
                    }
                    if (isset($known[$place['place_id']])) {
                        $search->duplicate_count++;

                        continue;
                    }
                    if ($remaining <= 0) {
                        $search->status = 'limit';
                        break;
                    }
                    FoundLead::create([
                        'lead_search_id' => $search->id, 'business_type' => $query['type'], 'keyword' => $query['term'],
                        'city' => $place['city'] ?: $query['city'], 'state' => $place['state'] ?: $search->state,
                        'phone' => $place['phone'] ? mb_substr($place['phone'], 0, 30) : null,
                        'website' => $place['website'] ? mb_substr($place['website'], 0, 500) : null,
                        'address' => $place['address'] ? mb_substr($place['address'], 0, 500) : null,
                    ] + array_intersect_key($place, array_flip(['place_id', 'name', 'category', 'pincode', 'rating', 'reviews', 'maps_url', 'lat', 'lng'])));
                    $known[$place['place_id']] = true;
                    $search->found_count++;
                    $remaining--;
                }

                if ($search->status === 'running') {
                    $morePages = $result['next'] && $search->page + 1 < GooglePlaces::MAX_PAGES;
                    $search->page_token = $morePages ? $result['next'] : null;
                    $search->page = $morePages ? $search->page + 1 : 0;
                    $search->next_query += $morePages ? 0 : 1;
                    if ($search->next_query >= count($search->queries)) {
                        $search->status = 'done';
                    } elseif ($remaining <= 0) {
                        $search->status = 'limit';
                    }
                }
                $search->save();
            });

            return $search;
        });
    }

    protected static function sameState(string $a, string $b): bool
    {
        $norm = fn ($s) => preg_replace('/[^a-z]/', '', strtolower(str_replace(['&', 'NCT of '], ['and', ''], $s)));

        return $norm($a) === $norm($b) || str_contains($norm($a), $norm($b)) || str_contains($norm($b), $norm($a));
    }

    /** Phone keys (last 10 digits) of leads and customers already on file, to mark found businesses we already know. */
    public static function knownPhones(Collection $found): array
    {
        $keys = $found->map->phoneKey()->filter()->unique()->values();
        if ($keys->isEmpty()) {
            return [];
        }
        $match = fn ($q) => $q->where(function ($w) use ($keys) {
            foreach ($keys as $k) {
                $w->orWhere('phone', 'like', '%'.substr($k, 0, 5).'%'.substr($k, 5));
            }
        });
        $known = [];
        foreach ($match(Lead::query())->get(['code', 'phone']) as $l) {
            $known[FoundLead::phoneKeyOf($l->phone)] ??= 'Lead '.$l->code;
        }
        foreach ($match(Customer::query())->get(['code', 'phone']) as $c) {
            $known[FoundLead::phoneKeyOf($c->phone)] ??= 'Customer '.$c->code;
        }

        return $known;
    }

    /**
     * Adds found businesses to Leads (source Google Maps), skipping any already added.
     *
     * @return Collection<int, Lead>
     */
    public static function addToLeads(Collection $found, User $by): Collection
    {
        return DB::transaction(fn () => $found->where('status', '!=', 'added')->map(function (FoundLead $f) use ($by) {
            $notes = collect([
                'Found on Google Maps by Lead Finder'.($f->keyword ? " (searched \"{$f->keyword}\")" : '').'.',
                $f->category ? "Category: {$f->category}" : null,
                $f->website ? "Website: {$f->website}" : null,
                $f->rating ? "Google rating: {$f->rating} ({$f->reviews} reviews)" : null,
                $f->maps_url ? "Map: {$f->maps_url}" : null,
            ])->filter()->join("\n");

            $lead = new Lead([
                'enquiry_date' => today(), 'company_name' => mb_substr($f->name, 0, 191), 'phone' => mb_substr((string) $f->phone, 0, 20),
                'city' => $f->city, 'state' => $f->state, 'address' => $f->address, 'industry' => $f->business_type ?? 'other',
                'source' => 'google_maps', 'source_detail' => mb_substr($f->keyword ?? $f->category ?? '', 0, 150) ?: null,
                'status' => 'new', 'assigned_to' => $by->id, 'notes' => $notes,
            ]);
            $lead->created_by = $by->id;
            $lead->save();
            $f->forceFill(['status' => 'added', 'lead_id' => $lead->id])->save();

            return $lead;
        })->values());
    }
}
