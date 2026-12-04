<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Text search on Google Places API (New), with the key from Administration → Settings → Google Places. */
class GooglePlaces
{
    /** Google gives at most 20 places a page and 3 pages (60 places) a query. */
    public const PAGE_SIZE = 20;

    public const MAX_PAGES = 3;

    protected const FIELDS = [
        'places.id', 'places.displayName', 'places.formattedAddress', 'places.addressComponents', 'places.nationalPhoneNumber',
        'places.internationalPhoneNumber', 'places.websiteUri', 'places.rating', 'places.userRatingCount', 'places.googleMapsUri',
        'places.location', 'places.businessStatus', 'places.primaryTypeDisplayName', 'nextPageToken',
    ];

    public static function configured(): bool
    {
        return filled(config('services.google_places.key'));
    }

    /**
     * One page of businesses for a search like "pharmaceutical manufacturer in Pune, Maharashtra".
     *
     * @return array{places: array<int, array>, next: ?string}
     */
    public static function search(string $query, ?string $pageToken = null, int $pageSize = self::PAGE_SIZE): array
    {
        if (! static::configured()) {
            throw new RuntimeException('Google Places is not set up: enter the API key in Administration → Settings → Google Places.');
        }

        $response = Http::withHeaders([
            'X-Goog-Api-Key' => config('services.google_places.key'),
            'X-Goog-FieldMask' => implode(',', self::FIELDS),
        ])->acceptJson()->timeout(25)->post('https://places.googleapis.com/v1/places:searchText', array_filter([
            'textQuery' => $query,
            'pageSize' => min(self::PAGE_SIZE, max(1, $pageSize)),
            'regionCode' => config('services.google_places.region') ?: 'IN',
            'languageCode' => 'en',
            'pageToken' => $pageToken,
        ]));

        if ($response->failed()) {
            throw new RuntimeException('Google Places said: '.($response->json('error.message') ?? $response->status().' '.$response->reason()));
        }

        return [
            'places' => array_map([static::class, 'normalise'], $response->json('places') ?? []),
            'next' => $response->json('nextPageToken'),
        ];
    }

    protected static function normalise(array $p): array
    {
        $part = function (string $type) use ($p) {
            foreach ($p['addressComponents'] ?? [] as $c) {
                if (in_array($type, $c['types'] ?? [], true)) {
                    return $c['longText'] ?? null;
                }
            }

            return null;
        };

        return [
            'place_id' => $p['id'],
            'name' => $p['displayName']['text'] ?? 'Unnamed business',
            'category' => $p['primaryTypeDisplayName']['text'] ?? null,
            'address' => $p['formattedAddress'] ?? null,
            'city' => $part('locality') ?? $part('administrative_area_level_3') ?? $part('administrative_area_level_2'),
            'state' => $part('administrative_area_level_1'),
            'pincode' => $part('postal_code'),
            'phone' => $p['nationalPhoneNumber'] ?? $p['internationalPhoneNumber'] ?? null,
            'website' => $p['websiteUri'] ?? null,
            'rating' => $p['rating'] ?? null,
            'reviews' => $p['userRatingCount'] ?? null,
            'maps_url' => $p['googleMapsUri'] ?? null,
            'lat' => $p['location']['latitude'] ?? null,
            'lng' => $p['location']['longitude'] ?? null,
            'business_status' => $p['businessStatus'] ?? null,
        ];
    }
}
