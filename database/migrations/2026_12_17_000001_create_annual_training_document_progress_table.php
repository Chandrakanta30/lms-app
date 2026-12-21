<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annual_training_document_progress', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('document_id');
            $table->unsignedInteger('unlock_day');
            $table->enum('status', ['locked', 'unlocked', 'completed'])->default('locked');
            $table->timestamp('unlocked_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'exam_id', 'document_id'], 'annual_doc_progress_user_exam_doc_unique');
            $table->index(['user_id', 'exam_id', 'unlock_day', 'status'], 'annual_doc_progress_batch_idx');
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('annual_training_document_progress');
    }
};
