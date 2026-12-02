<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_email')->nullable();
            $table->foreignId('faq_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject')->nullable();
            $table->string('original_locale', 5);
            $table->text('original_body');
            $table->text('translated_body')->nullable();
            $table->json('chat_transcript')->nullable();
            $table->string('status')->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('user_id');
            // A vendégként beadott jegyek a hitelesített e-mail-cím alapján a
            // "saját jegyeim" listába kerülnek (User::visibleSupportTickets());
            // a cím kisbetűsítve tárolódik (SupportTicket::guestEmail()).
            $table->index('guest_email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
    }
};
