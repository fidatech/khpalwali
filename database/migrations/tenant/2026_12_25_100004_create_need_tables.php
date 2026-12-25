<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How much help a family needs: a check has two visits by two people; when they disagree the shura decides. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('need_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('open')->index();       // open, deciding, done, cancelled
            $table->string('level', 10)->nullable();
            $table->text('reason')->nullable();                           // encrypted: why the family was put forward
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->date('expires_on')->nullable();
            $table->timestamps();
        });

        Schema::create('need_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('need_check_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('visited_on')->nullable();
            $table->text('answers')->nullable();                          // encrypted
            $table->unsignedSmallInteger('score')->nullable();
            $table->string('level', 10)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['need_check_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('need_visits');
        Schema::dropIfExists('need_checks');
    }
};
