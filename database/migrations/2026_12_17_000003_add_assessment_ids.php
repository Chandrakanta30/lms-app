<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_user', function (Blueprint $table) {
            $table->string('assessment_id', 8)->nullable()->unique();
        });
        Schema::table('exam_results', function (Blueprint $table) {
            $table->string('assessment_id', 8)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('exam_results', function (Blueprint $table) {
            $table->dropIndex(['assessment_id']);
            $table->dropColumn('assessment_id');
        });
        Schema::table('training_user', function (Blueprint $table) {
            $table->dropUnique(['assessment_id']);
            $table->dropColumn('assessment_id');
        });
    }
};
