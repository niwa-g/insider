<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_greetings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('client_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('token', 64)->unique();
            $table->string('occasion')->default('new_year');
            $table->unsignedSmallInteger('year');
            $table->string('headline');
            $table->text('personal_message')->nullable();
            $table->string('signature')->nullable();
            $table->string('status')->default('draft')->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->boolean('hide_message_after_open')->default(false);
            $table->boolean('show_year_together')->default(true);
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->unsignedInteger('open_count')->default(0);
            $table->timestamp('message_consumed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'status']);
            $table->index(['client_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_greetings');
    }
};
