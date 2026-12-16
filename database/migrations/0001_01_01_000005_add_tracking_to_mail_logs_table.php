<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('mail-log.connection') ?: null;
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->table($this->table(), function (Blueprint $table): void {
            $table->string('tracking_token', 32)->nullable()->unique();
            $table->unsignedInteger('opens_count')->default(0);
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->unsignedInteger('clicks_count')->default(0);
            $table->timestamp('first_clicked_at')->nullable();
            $table->timestamp('last_clicked_at')->nullable();
            $table->string('last_clicked_url', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table($this->table(), function (Blueprint $table): void {
            $table->dropUnique(['tracking_token']);
            $table->dropColumn([
                'tracking_token', 'opens_count', 'first_opened_at', 'last_opened_at',
                'clicks_count', 'first_clicked_at', 'last_clicked_at', 'last_clicked_url',
            ]);
        });
    }

    private function table(): string
    {
        return (string) config('mail-log.tables.events', 'mail_logs');
    }
};
