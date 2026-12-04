<?php

use App\Models\Neck;
use Illuminate\Database\Migrations\Migration;

/**
 * Inner / outer diameter are no longer neck parameters: regenerate neck names without them.
 * The old values are left in their columns, untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Neck::orderBy('id')->get() as $neck) {
            $name = $neck->generateName();
            if ($name !== $neck->name) {
                $neck->name = $name;
                $neck->saveQuietly();
            }
        }
    }

    public function down(): void
    {
        // Names are regenerated from the specs; nothing to restore.
    }
};
