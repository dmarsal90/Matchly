<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing rows get their city on the next ingestion run, which rewrites every attribute.
        Schema::table('job_listings', function (Blueprint $table): void {
            $table->string('city', 80)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->index(['country_code', 'city']);
        });

        Schema::create('job_apply_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->string('publisher', 120);
            $table->string('url', 2000);
            $table->boolean('is_direct')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_apply_options');
        Schema::table('job_listings', function (Blueprint $table): void {
            $table->dropIndex(['country_code', 'city']);
            $table->dropColumn(['city', 'country_code']);
        });
    }
};
