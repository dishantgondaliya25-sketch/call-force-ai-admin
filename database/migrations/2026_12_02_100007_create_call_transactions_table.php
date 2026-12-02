<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
            $table->foreignId('campaign_contact_id')->nullable()->constrained('campaign_contacts')->nullOnDelete();
            $table->string('call_id', 64)->unique();
            $table->string('direction', 16)->default('outbound')->index();
            $table->string('from_number', 32);
            $table->string('to_number', 32);
            $table->unsignedInteger('call_duration')->default(0);
            $table->decimal('cost', 10, 4)->default(0);
            $table->decimal('revenue', 10, 4)->default(0);
            $table->decimal('profit', 10, 4)->default(0)->index();
            $table->string('status', 24)->default('answered')->index();
            $table->timestamp('transaction_date')->index();
            $table->timestamps();

            $table->index(['organization_id', 'transaction_date']);
            $table->index(['agent_id', 'transaction_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_transactions');
    }
};
