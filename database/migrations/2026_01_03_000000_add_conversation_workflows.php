<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('ticket_messages')->cascadeOnDelete();
            $table->string('disk_key', 120)->unique();
            $table->string('display_name', 160);
            $table->string('media_type', 40);
            $table->unsignedInteger('bytes');
            $table->string('scan_state', 20);
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 120)->unique();
            $table->string('recipient');
            $table->string('kind', 30);
            $table->string('state', 20)->default('pending');
            $table->unsignedInteger('tries')->default(0);
            $table->timestamp('next_try_at');
            $table->uuid('lease')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->string('last_error_code', 40)->nullable();
            $table->timestamps();
            $table->index(['state', 'next_try_at']);
        });

        Schema::create('canned_replies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('department_id');
            $table->string('title', 120);
            $table->text('body');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->foreign(['workspace_id', 'department_id'])->references(['workspace_id', 'id'])->on('departments')->cascadeOnDelete();
            $table->unique(['workspace_id', 'department_id', 'title']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canned_replies');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('attachments');
    }
};
