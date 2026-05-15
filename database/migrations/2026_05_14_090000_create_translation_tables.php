<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('translation_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->timestamps();
        });

        Schema::create('translation_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('translation_key_tag', function (Blueprint $table) {
            $table->foreignId('translation_key_id')->constrained('translation_keys')->cascadeOnDelete();
            $table->foreignId('translation_tag_id')->constrained('translation_tags')->cascadeOnDelete();

            $table->primary(['translation_key_id', 'translation_tag_id']);
            $table->index('translation_tag_id');
        });

        Schema::create('translation_texts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('translation_key_id')->constrained('translation_keys')->cascadeOnDelete();
            $table->string('locale', 16);
            $table->text('content');
            $table->timestamps();

            $table->unique(['translation_key_id', 'locale']);
            $table->index(['locale', 'translation_key_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('translation_texts');
        Schema::dropIfExists('translation_key_tag');
        Schema::dropIfExists('translation_tags');
        Schema::dropIfExists('translation_keys');
    }
};
