<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // WhatsApp Chat: one row per number we talk to, and every message in or out.
        Schema::create('wa_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('wa_id', 20)->unique();          // number with country code, digits only
            $table->string('name', 150)->nullable();        // as saved here
            $table->string('profile_name', 150)->nullable(); // their WhatsApp profile name
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('last_incoming_at')->nullable(); // free-form replies allowed for 24 hours after this
            $table->string('last_preview', 191)->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamps();
            $table->index('last_message_at');
        });

        Schema::create('wa_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_contact_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3);                 // in, out
            $table->string('wamid', 191)->nullable()->unique(); // WhatsApp's message id
            $table->string('type', 20)->default('text');    // text, image, document, audio, video, sticker, location, template, reaction, button, unsupported
            $table->text('body')->nullable();               // text, caption or template text
            $table->string('media_id', 100)->nullable();
            $table->string('media_path', 500)->nullable();  // on the local (private) disk once downloaded
            $table->string('media_mime', 100)->nullable();
            $table->string('file_name', 191)->nullable();
            $table->string('template_name', 100)->nullable();
            $table->string('reply_to', 191)->nullable();    // wamid this message replies to
            $table->string('status', 15)->default('received'); // received, sending, sent, delivered, read, failed
            $table->string('error', 500)->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('message_at')->nullable();
            $table->timestamps();
            $table->index(['wa_contact_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_messages');
        Schema::dropIfExists('wa_contacts');
    }
};
