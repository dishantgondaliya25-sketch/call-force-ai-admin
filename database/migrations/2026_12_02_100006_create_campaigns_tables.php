<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('outbound_phone_number', 32);
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->unsignedSmallInteger('concurrency_limit')->default(3);
            $table->json('settings')->nullable();
            $table->unsignedInteger('total_contacts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['agent_id', 'status']);
        });

        Schema::create('campaign_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('phone_number', 32);
            $table->string('name')->nullable();
            $table->text('context')->nullable();
            $table->json('custom_columns')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->unsignedInteger('call_duration')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('final_status', 32)->nullable();
            $table->text('error_details')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'status']);
            $table->index(['organization_id', 'phone_number', 'status'], 'cc_org_phone_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_contacts');
        Schema::dropIfExists('campaigns');
    }
};
