<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Company settings edited from Administration → Settings and stored in the `settings` table.
 *
 * Every field below says which config values it drives. At boot, apply() writes the saved values over the
 * .env defaults, so the rest of the app keeps reading config('company.name'), config('mail.*') and so on.
 * A field left blank falls back to its .env value. Secrets (passwords, API keys) are stored encrypted.
 *
 * To add a setting: add a field to sections(); it shows on the Settings page and is saved with no other change.
 */
class Settings
{
    protected const CACHE_KEY = 'app-settings.v1';

    /** Values from .env, captured before saved settings are applied. */
    protected static array $defaults = [];

    /** The .env value of every config key a setting can change. */
    protected static array $original = [];

    protected static ?array $saved = null;

    /**
     * The Settings page, section by section.
     *
     * Field keys: label, type (text|email|url|number|textarea|password|select|toggle|image), config (config keys
     * it sets), hint, placeholder, options (select), required, max, upper, transform (stored value → config value),
     * default (the value in use when nothing is saved, if it isn't simply the first config key's .env value).
     */
    public static function sections(): array
    {
        return [
            'company' => [
                'label' => 'Company', 'icon' => 'home',
                'intro' => 'Your business details. They appear in the sidebar, on invoices, salary slips, emails and printouts.',
                'fields' => [
                    'company_name' => ['label' => 'Company name', 'type' => 'text', 'required' => true, 'max' => 150, 'config' => ['company.name', 'app.name']],
                    'company_legal_name' => ['label' => 'Name on bills', 'type' => 'text', 'max' => 150, 'config' => ['company.legal_name'], 'hint' => 'Printed on invoices, orders, notes and challans. Blank uses the company name.'],
                    'company_msme' => ['label' => 'MSME registration no.', 'type' => 'text', 'max' => 50, 'config' => ['company.msme'], 'placeholder' => 'UDYAM-…'],
                    'company_tagline' => ['label' => 'Tagline', 'type' => 'text', 'max' => 150, 'config' => ['company.tagline'], 'placeholder' => 'e.g. PET preforms & bottles manufacturer'],
                    'company_description' => ['label' => 'Business description', 'type' => 'textarea', 'max' => 5000, 'config' => ['company.description'], 'hint' => 'What the business does. Also given to the AI assistant as background.'],
                    'company_phone' => ['label' => 'Phone', 'type' => 'text', 'max' => 50, 'config' => ['company.phone']],
                    'company_email' => ['label' => 'Email', 'type' => 'email', 'max' => 150, 'config' => ['company.email']],
                    'company_website' => ['label' => 'Website', 'type' => 'url', 'max' => 191, 'config' => ['company.website'], 'placeholder' => 'https://'],
                    'company_address' => ['label' => 'Address', 'type' => 'textarea', 'max' => 500, 'config' => ['company.address']],
                    'company_state' => ['label' => 'State', 'type' => 'text', 'max' => 100, 'config' => ['company.state'], 'hint' => 'A POS bill to a customer in another state is charged IGST.'],
                    'company_gstin' => ['label' => 'GSTIN', 'type' => 'text', 'max' => 15, 'config' => ['company.gstin'], 'upper' => true],
                    'company_pan' => ['label' => 'PAN', 'type' => 'text', 'max' => 10, 'config' => ['company.pan'], 'upper' => true],
                ],
            ],
            'invoice' => [
                'label' => 'Invoice & bank', 'icon' => 'document',
                'intro' => 'Printed at the bottom of POS invoices so customers know where to pay.',
                'fields' => [
                    'bank_name' => ['label' => 'Bank name', 'type' => 'text', 'max' => 150, 'config' => ['company.bank.name']],
                    'bank_account_name' => ['label' => 'Account holder name', 'type' => 'text', 'max' => 150, 'config' => ['company.bank.account_name']],
                    'bank_account_number' => ['label' => 'Account number', 'type' => 'text', 'max' => 40, 'config' => ['company.bank.account_number']],
                    'bank_ifsc' => ['label' => 'IFSC', 'type' => 'text', 'max' => 11, 'config' => ['company.bank.ifsc'], 'upper' => true],
                    'bank_branch' => ['label' => 'Branch', 'type' => 'text', 'max' => 150, 'config' => ['company.bank.branch']],
                    'bank_swift' => ['label' => 'SWIFT code', 'type' => 'text', 'max' => 15, 'config' => ['company.bank.swift'], 'upper' => true],
                    'company_upi' => ['label' => 'UPI ID', 'type' => 'text', 'max' => 100, 'config' => ['company.upi'], 'placeholder' => 'name@bank'],
                    'invoice_terms' => ['label' => 'Invoice terms', 'type' => 'textarea', 'max' => 2000, 'config' => ['company.invoice_terms'], 'placeholder' => "e.g. Goods once sold will not be taken back.\nSubject to local jurisdiction."],
                    'invoice_declaration' => ['label' => 'Declaration on tax invoice', 'type' => 'textarea', 'max' => 1000, 'config' => ['company.invoice_declaration']],
                    'order_declaration' => ['label' => 'Declaration on sales order', 'type' => 'textarea', 'max' => 1000, 'config' => ['company.order_declaration']],
                ],
            ],
            'branding' => [
                'label' => 'Logo', 'icon' => 'eye',
                'intro' => 'Shown in the sidebar, the sign-in page, invoices and salary slips. Without one, the built-in logo is used.',
                'fields' => [
                    'company_logo' => ['label' => 'Logo', 'type' => 'image', 'config' => ['company.logo'], 'hint' => 'PNG with a transparent background works best. Up to 2 MB.'],
                    'company_favicon' => ['label' => 'Browser tab icon', 'type' => 'image', 'config' => ['company.favicon'], 'hint' => 'A small square image. Without one, the logo is used.'],
                ],
            ],
            'email' => [
                'label' => 'Email (SMTP)', 'icon' => 'mail',
                'intro' => 'The mailbox the ERP sends email from. For Hostinger: host smtp.hostinger.com, port 465, SSL, and your full email address and its password.',
                'fields' => [
                    'mail_mailer' => ['label' => 'Send email', 'type' => 'select', 'options' => ['smtp' => 'Through SMTP (Hostinger, Gmail, …)', 'log' => "Don't send — write to the log file (testing)"], 'config' => ['mail.default']],
                    'mail_host' => ['label' => 'SMTP host', 'type' => 'text', 'max' => 191, 'config' => ['mail.mailers.smtp.host'], 'placeholder' => 'smtp.hostinger.com'],
                    'mail_port' => ['label' => 'Port', 'type' => 'number', 'config' => ['mail.mailers.smtp.port'], 'placeholder' => '465', 'transform' => fn ($v) => (int) $v],
                    'mail_encryption' => ['label' => 'Encryption', 'type' => 'select', 'options' => ['ssl' => 'SSL (port 465)', 'tls' => 'TLS / STARTTLS (port 587)', 'none' => 'None'],
                        'config' => ['mail.mailers.smtp.scheme'], 'transform' => fn ($v) => $v === 'ssl' ? 'smtps' : 'smtp',
                        'default' => fn () => config('mail.mailers.smtp.scheme') === 'smtps' || (int) config('mail.mailers.smtp.port') === 465 ? 'ssl' : 'tls'],
                    'mail_username' => ['label' => 'Username', 'type' => 'text', 'max' => 191, 'config' => ['mail.mailers.smtp.username'], 'placeholder' => 'you@yourdomain.com'],
                    'mail_password' => ['label' => 'Password', 'type' => 'password', 'max' => 191, 'config' => ['mail.mailers.smtp.password']],
                    'mail_from_address' => ['label' => 'From address', 'type' => 'email', 'max' => 191, 'config' => ['mail.from.address'], 'hint' => 'Usually the same as the username.'],
                    'mail_from_name' => ['label' => 'From name', 'type' => 'text', 'max' => 150, 'config' => ['mail.from.name'], 'hint' => 'Blank uses the company name.'],
                ],
            ],
            'whatsapp' => [
                'label' => 'WhatsApp', 'icon' => 'refresh',
                'intro' => 'WhatsApp Business (Cloud) API from Meta. Find these in Meta for Developers → your app → WhatsApp → API Setup. Use a permanent (system user) access token. To receive messages, add the webhook shown below in Meta and subscribe to "messages".',
                'fields' => [
                    'whatsapp_enabled' => ['label' => 'Send WhatsApp messages', 'type' => 'toggle', 'config' => ['services.whatsapp.enabled'], 'transform' => fn ($v) => (bool) $v],
                    'whatsapp_number' => ['label' => 'Business WhatsApp number', 'type' => 'text', 'max' => 20, 'config' => ['services.whatsapp.number'], 'placeholder' => '9198XXXXXXXX'],
                    'whatsapp_phone_number_id' => ['label' => 'Phone number ID', 'type' => 'text', 'max' => 50, 'config' => ['services.whatsapp.phone_number_id']],
                    'whatsapp_business_account_id' => ['label' => 'WhatsApp Business Account ID', 'type' => 'text', 'max' => 50, 'config' => ['services.whatsapp.business_account_id']],
                    'whatsapp_access_token' => ['label' => 'Access token', 'type' => 'password', 'max' => 1000, 'config' => ['services.whatsapp.token']],
                    'whatsapp_api_version' => ['label' => 'Graph API version', 'type' => 'text', 'max' => 10, 'config' => ['services.whatsapp.version'], 'placeholder' => 'v21.0'],
                    'whatsapp_verify_token' => ['label' => 'Webhook verify token', 'type' => 'text', 'max' => 100, 'config' => ['services.whatsapp.verify_token'], 'hint' => 'Any secret word you choose. Enter the same word in Meta when adding the webhook (shown below).'],
                    'whatsapp_app_secret' => ['label' => 'App secret', 'type' => 'password', 'max' => 200, 'config' => ['services.whatsapp.app_secret'], 'hint' => 'App settings → Basic → App secret. Used to check that incoming messages really come from Meta.'],
                    'whatsapp_country_code' => ['label' => 'Default country code', 'type' => 'text', 'max' => 4, 'config' => ['services.whatsapp.country_code'], 'placeholder' => '91', 'hint' => 'Added to 10-digit mobile numbers.'],
                ],
            ],
            'google' => [
                'label' => 'Google Places', 'icon' => 'search',
                'intro' => 'Powers Lead Finder. In Google Cloud Console: create a project, turn on billing, enable "Places API (New)", then APIs & Services → Credentials → Create API key. Restrict the key to Places API (New). Each search is billed by Google to that project.',
                'fields' => [
                    'google_places_key' => ['label' => 'Places API key', 'type' => 'password', 'max' => 200, 'config' => ['services.google_places.key'], 'placeholder' => 'AIza…'],
                    'lead_finder_daily_limit' => ['label' => 'Leads found per day (max 200)', 'type' => 'number', 'min' => 1, 'max_value' => 200,
                        'config' => ['services.google_places.daily_limit'], 'placeholder' => '200', 'transform' => fn ($v) => min(200, max(1, (int) $v)),
                        'hint' => 'Lead Finder stops for the day once this many new businesses are found. Resets at midnight.'],
                    'lead_finder_region' => ['label' => 'Country code', 'type' => 'text', 'max' => 2, 'upper' => true, 'config' => ['services.google_places.region'], 'placeholder' => 'IN'],
                ],
            ],
            'openai' => [
                'label' => 'OpenAI', 'icon' => 'beaker',
                'intro' => 'API key from platform.openai.com → API keys. Used by AI features; usage is billed to that OpenAI account.',
                'fields' => [
                    'openai_enabled' => ['label' => 'Use AI features', 'type' => 'toggle', 'config' => ['services.openai.enabled'], 'transform' => fn ($v) => (bool) $v],
                    'openai_api_key' => ['label' => 'API key', 'type' => 'password', 'max' => 500, 'config' => ['services.openai.key'], 'placeholder' => 'sk-…'],
                    'openai_model' => ['label' => 'Model', 'type' => 'text', 'max' => 100, 'config' => ['services.openai.model'], 'placeholder' => 'gpt-4o-mini'],
                    'openai_organization' => ['label' => 'Organization ID (optional)', 'type' => 'text', 'max' => 100, 'config' => ['services.openai.organization']],
                ],
            ],
        ];
    }

    /** Every field, keyed by setting key. */
    public static function fields(): array
    {
        return collect(static::sections())->flatMap(fn ($s) => $s['fields'])->all();
    }

    /** Writes saved settings over the .env values. Called once at boot; quietly does nothing before the table exists. */
    public static function apply(): void
    {
        $fields = static::fields();
        $touched = [...collect($fields)->pluck('config')->flatten()->all(), 'mail.mailers.smtp.url', 'mail.from.name'];
        if (! static::$original) {
            foreach ($fields as $key => $field) {
                static::$defaults[$key] = isset($field['default']) ? $field['default']() : config($field['config'][0]);
            }
            foreach ($touched as $configKey) {
                static::$original[$configKey] = config($configKey);
            }
        }

        // Start again from .env, so a setting cleared on the Settings page stops applying straight away.
        config(static::$original);

        foreach (array_keys(static::saved()) as $key) {
            $field = $fields[$key] ?? null;
            $value = static::get($key);
            if (! $field || $value === null || $value === '') {
                continue;
            }
            $value = isset($field['transform']) ? $field['transform']($value) : $value;
            foreach ($field['config'] as $configKey) {
                config([$configKey => $value]);
            }
        }

        // An SMTP host set here replaces any MAIL_URL from .env; the from name follows the company name unless set.
        if (static::filled('mail_host')) {
            config(['mail.mailers.smtp.url' => null]);
        }
        if (! static::filled('mail_from_name') && static::filled('company_name')) {
            config(['mail.from.name' => static::get('company_name')]);
        }
    }

    /** A setting's value: what was saved, or else its .env value. Secrets come back decrypted. */
    public static function get(string $key, mixed $default = null): mixed
    {
        $raw = static::saved()[$key] ?? null;
        if ($raw === null || $raw === '') {
            return static::$defaults[$key] ?? $default;
        }
        if ((static::fields()[$key]['type'] ?? null) === 'password') {
            try {
                return Crypt::decryptString($raw);
            } catch (DecryptException) {
                return null; // APP_KEY changed: the secret must be entered again.
            }
        }

        return $raw;
    }

    /** Whether a value was saved on the Settings page (not just inherited from .env). */
    public static function filled(string $key): bool
    {
        return (string) (static::saved()[$key] ?? '') !== '';
    }

    /** The value .env gives, shown as a hint next to a blank field. */
    public static function envDefault(string $key): mixed
    {
        return static::$defaults[$key] ?? null;
    }

    /**
     * Saves one section's values. Secrets left blank keep what was saved; images are stored on the public disk.
     *
     * @param  array<string, mixed>  $values  setting key => value (an UploadedFile for images)
     * @param  array<int, string>  $clear  keys to empty (a secret or image to remove)
     */
    public static function save(string $section, array $values, array $clear, ?int $by): void
    {
        $fields = static::sections()[$section]['fields'] ?? [];

        foreach ($fields as $key => $field) {
            $old = static::saved()[$key] ?? null;
            $type = $field['type'];

            if (in_array($key, $clear, true)) {
                $new = null;
            } elseif ($type === 'image') {
                if (! (($values[$key] ?? null) instanceof \Illuminate\Http\UploadedFile)) {
                    continue;
                }
                $new = $values[$key]->store('settings', 'public');
            } elseif ($type === 'password') {
                $plain = trim((string) ($values[$key] ?? ''));
                if ($plain === '') {
                    continue;
                }
                $new = Crypt::encryptString($plain);
            } elseif ($type === 'toggle') {
                $new = ! empty($values[$key]) ? '1' : '0';
            } else {
                $new = trim((string) ($values[$key] ?? ''));
                $new = ! empty($field['upper']) ? strtoupper($new) : $new;
                $new = $new === '' ? null : $new;
            }

            if ($type === 'image' && $old && $old !== $new) {
                Storage::disk('public')->delete($old);
            }
            Setting::updateOrCreate(['key' => $key], ['value' => $new, 'updated_by' => $by]);
        }

        static::flush();
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        static::$saved = null;
        static::apply();
    }

    /** Public URL of the logo: the uploaded one, or the built-in public/images/logo.png. */
    public static function logoUrl(): string
    {
        return static::imageUrl('company_logo') ?? asset('images/logo.png');
    }

    public static function faviconUrl(): string
    {
        return static::imageUrl('company_favicon') ?? static::logoUrl();
    }

    public static function imageUrl(string $key): ?string
    {
        $path = (string) (static::saved()[$key] ?? '');

        return $path !== '' && Storage::disk('public')->exists($path) ? asset('storage/'.$path) : null;
    }

    /** setting key => stored value, cached until the next save. */
    protected static function saved(): array
    {
        if (static::$saved !== null) {
            return static::$saved;
        }

        try {
            // Before the table exists the callback gives null, which is not kept, so it is looked for again next time.
            return static::$saved = Cache::rememberForever(self::CACHE_KEY, fn () => Schema::hasTable('settings')
                ? Setting::pluck('value', 'key')->all()
                : null) ?? [];
        } catch (Throwable) {
            return static::$saved = []; // No database yet (fresh install, artisan commands before migrating).
        }
    }
}
