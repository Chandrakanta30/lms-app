<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('annual_training_document_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('document_id');
            $table->enum('action', ['opened', 'completed']);
            $table->timestamp('viewed_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'exam_id', 'document_id'], 'annual_doc_logs_user_exam_doc_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annual_training_document_logs');
    }
};
