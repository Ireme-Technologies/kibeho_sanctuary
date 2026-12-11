<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->json('locales')->nullable());

        Schema::create('content_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('author_name')->nullable();
            $table->string('type', 20);                 // create|update|delete|publish|translation|restore
            $table->string('status', 20)->index();      // pending|returned|published|withdrawn
            $table->string('subject_type', 60);         // route segment, e.g. "news"
            $table->string('subject_id', 191)->nullable();
            $table->string('label')->nullable();
            $table->string('method', 10)->nullable();
            $table->string('path')->nullable();
            $table->longText('payload')->nullable();
            $table->longText('before')->nullable();
            $table->string('base_hash', 40)->nullable();
            $table->text('comment')->nullable();
            $table->string('reviewer_name')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('translation_states', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 60);
            $table->string('subject_id', 191);
            $table->string('locale', 12);
            $table->string('source_hash', 40);
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id', 'locale']);
        });

        Schema::table('media', function (Blueprint $table) {
            $table->text('caption')->nullable();
            $table->string('photographer')->nullable();
            $table->string('copyright')->nullable();
            $table->string('usage_rights', 30)->nullable(); // unknown|owned|licensed|restricted
            $table->date('taken_on')->nullable();
            $table->string('location')->nullable();
            $table->json('tags')->nullable();
            $table->string('original_path')->nullable();
        });

        Schema::table('pilgrim_enquiries', fn (Blueprint $table) => $table->boolean('publish_consent')->default(false));

        // The ToR launches in four languages. Others stay in the CMS as drafts.
        $i18n = Setting::query()->where('key', 'i18n')->first();
        if ($i18n && is_array($i18n->value) && is_array($i18n->value['languages'] ?? null)) {
            $value = $i18n->value;
            foreach ($value['languages'] as &$language) {
                if (! in_array($language['code'] ?? '', ['en', 'rw', 'fr', 'de'], true)) {
                    $language['public'] = false;
                }
            }
            unset($language);
            $i18n->update(['value' => $value]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_changes');
        Schema::dropIfExists('translation_states');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('locales'));
        Schema::table('pilgrim_enquiries', fn (Blueprint $table) => $table->dropColumn('publish_consent'));
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn([
            'caption', 'photographer', 'copyright', 'usage_rights', 'taken_on', 'location', 'tags', 'original_path',
        ]));
    }
};
