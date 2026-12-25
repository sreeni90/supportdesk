<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('opening_priority', 20)->default('normal');
            $table->json('first_response_hours')->nullable();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('first_reply_due_at')->nullable();
            $table->unsignedBigInteger('sla_department_id')->nullable();
            $table->index(['workspace_id', 'first_reply_at', 'first_reply_due_at'], 'tickets_sla_queue');
            $table->index(['workspace_id', 'sla_department_id', 'first_reply_due_at'], 'tickets_sla_report');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex('tickets_sla_queue');
            $table->dropIndex('tickets_sla_report');
            $table->dropColumn(['first_reply_due_at', 'sla_department_id']);
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn(['opening_priority', 'first_response_hours']);
        });
    }
};
