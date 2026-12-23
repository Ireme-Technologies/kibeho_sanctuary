<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->longText('body')->nullable();
            $table->string('category', 100)->nullable();
            $table->string('image', 500)->nullable();
            $table->string('file_url', 500)->nullable();
            $table->string('file_name')->nullable();
            $table->date('published_at')->nullable();
            $table->date('pinned_until')->nullable();
            $table->boolean('is_published')->default(true);
            $table->json('translations')->nullable();
            $table->timestamps();
        });

        // One row per view, share or download. No IP address or name is kept.
        Schema::create('site_events', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 40);
            $table->string('subject_id', 191);
            $table->string('action', 30);
            $table->string('channel', 30)->nullable();
            $table->string('source', 30)->nullable();
            $table->string('locale', 10)->nullable();
            $table->string('device', 10)->nullable();
            $table->char('visitor', 16)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id', 'action']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_events');
        Schema::dropIfExists('announcements');
    }
};
