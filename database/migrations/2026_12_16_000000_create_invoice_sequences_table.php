<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('invoice-number.connection');
    }

    public function up(): void
    {
        Schema::create(config('invoice-number.table', 'invoice_sequences'), function (Blueprint $table): void {
            $table->string('series', 100);
            $table->string('period', 50);
            $table->unsignedBigInteger('last_number');
            $table->dateTime('updated_at')->nullable();

            $table->primary(['series', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('invoice-number.table', 'invoice_sequences'));
    }
};
