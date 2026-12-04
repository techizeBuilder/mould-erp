<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lead Finder: a search (business types × keywords × cities) is run query by query against Google Places.
        Schema::create('lead_searches', function (Blueprint $table) {
            $table->id();
            $table->json('business_types')->nullable();
            $table->json('keywords')->nullable();
            $table->string('state', 100);
            $table->json('cities');
            $table->json('queries');                       // every "keyword in city, state" to run
            $table->unsignedSmallInteger('next_query')->default(0);
            $table->string('page_token', 1000)->nullable(); // the next page of the query being run
            $table->unsignedTinyInteger('page')->default(0);
            $table->unsignedInteger('found_count')->default(0);     // new businesses saved
            $table->unsignedInteger('duplicate_count')->default(0); // already found by an earlier search
            $table->string('status', 20)->default('running');      // running, done, limit, failed, stopped
            $table->string('error', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('found_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_search_id')->nullable()->constrained()->nullOnDelete();
            $table->string('place_id', 191)->unique();
            $table->string('name');
            $table->string('category', 150)->nullable();
            $table->string('business_type', 30)->nullable(); // Lead::INDUSTRIES key it was searched for
            $table->string('keyword', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('website', 500)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->decimal('rating', 2, 1)->nullable();
            $table->unsignedInteger('reviews')->nullable();
            $table->string('maps_url', 500)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('status', 20)->default('new'); // new, added (to Leads), ignored
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('found_leads');
        Schema::dropIfExists('lead_searches');
    }
};
