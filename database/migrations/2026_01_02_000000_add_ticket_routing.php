<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_agents', function (Blueprint $table) {
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->primary(['workspace_id', 'department_id', 'user_id']);
            $table->index(['workspace_id', 'user_id']);
            $table->foreign(['workspace_id', 'department_id'])->references(['workspace_id', 'id'])->on('departments')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'user_id'])->references(['workspace_id', 'user_id'])->on('memberships')->cascadeOnDelete();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('routing_version')->default(0);
            $table->index(['workspace_id', 'assignee_id', 'state']);
        });

        Schema::create('ticket_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('ticket_id');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('event', 50);
            $table->timestamp('occurred_at');
            $table->json('internal_data');
            $table->foreign(['workspace_id', 'ticket_id'])->references(['workspace_id', 'id'])->on('tickets')->cascadeOnDelete();
            $table->index(['workspace_id', 'ticket_id', 'occurred_at'], 'ticket_event_timeline');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_events');

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'assignee_id', 'state']);
            $table->dropConstrainedForeignId('assignee_id');
            $table->dropColumn('routing_version');
        });

        Schema::dropIfExists('department_agents');
    }
};
