<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('locale', 16)->default('en');
            $table->string('timezone', 64)->default('UTC');
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestamp('active_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->primary(['workspace_id', 'user_id']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['workspace_id', 'id']);
            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('department_id');
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->ulid('reference')->unique();
            $table->uuid('opening_key');
            $table->string('subject', 160);
            $table->string('priority', 20)->default('normal');
            $table->string('state', 24)->default('open');
            $table->timestamp('first_reply_at')->nullable();
            $table->timestamp('last_activity_at');
            $table->timestamps();
            $table->foreign(['workspace_id', 'department_id'])->references(['workspace_id', 'id'])->on('departments');
            $table->unique(['workspace_id', 'id']);
            $table->unique(['workspace_id', 'customer_id', 'opening_key']);
            $table->index(['workspace_id', 'customer_id', 'last_activity_at']);
            $table->index(['workspace_id', 'department_id', 'state']);
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('ticket_id');
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('visibility', 20);
            $table->text('body');
            $table->uuid('request_key');
            $table->timestamps();
            $table->foreign(['workspace_id', 'ticket_id'])->references(['workspace_id', 'id'])->on('tickets')->cascadeOnDelete();
            $table->unique(['ticket_id', 'request_key']);
            $table->index(['ticket_id', 'visibility', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('workspaces');
    }
};
