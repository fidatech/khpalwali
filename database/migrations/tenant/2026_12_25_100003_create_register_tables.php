<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The register: households (families), people, and marriages. The family tree is made from father, mother and marriage. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->foreignId('clan_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('head_id')->nullable()->index();
            $table->string('country', 100)->default('Afghanistan')->index();
            $table->string('province', 100)->nullable()->index();
            $table->string('district', 100)->nullable();
            // encrypted: read only by those who may see contacts, and every look is written in the audit log
            $table->text('address')->nullable();
            $table->text('phone')->nullable();
            $table->text('whatsapp')->nullable();
            $table->text('notes')->nullable();
            $table->string('need_level', 10)->nullable()->index();       // none, medium, high, urgent; empty = never checked
            $table->date('need_expires_on')->nullable()->index();
            $table->date('consent_on')->nullable();                      // the head of the family agreed to be registered
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            // an ancestor in the tree may belong to no household of today
            $table->foreignId('family_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('clan_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('relation', 30)->default('other');            // to the head of the family
            $table->string('name', 150);
            $table->string('name_key', 150)->index();                    // the name with its spellings made equal, to find doubles
            $table->string('gender', 1)->index();                        // m or f
            $table->boolean('name_visible')->default(true);              // off for women until they choose otherwise
            $table->foreignId('father_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('mother_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('father_name', 150)->nullable();
            $table->string('father_key', 150)->nullable()->index();
            $table->string('grandfather_name', 150)->nullable();
            $table->unsignedSmallInteger('birth_year')->nullable()->index();
            $table->boolean('is_living')->default(true)->index();
            $table->unsignedSmallInteger('death_year')->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->string('education', 30)->nullable()->index();
            $table->string('work_status', 30)->nullable()->index();
            $table->string('profession', 150)->nullable();
            $table->string('skills', 255)->nullable();
            $table->boolean('can_help')->default(false);                 // offers his skill to the community
            $table->string('country', 100)->nullable();                  // only when he lives away from the family
            $table->string('province', 100)->nullable();
            $table->text('phone')->nullable();                           // encrypted
            $table->string('told_by', 150)->nullable();                  // who gave this information
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('marriages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('husband_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('wife_id')->constrained('people')->cascadeOnDelete();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('wife_tribe', 150)->nullable();               // when she comes from another tribe
            $table->boolean('ended')->default(false);
            $table->timestamps();
            $table->unique(['husband_id', 'wife_id']);
        });
    }

    public function down(): void
    {
        foreach (['marriages', 'people', 'families'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
