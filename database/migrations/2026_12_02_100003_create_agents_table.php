<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name')->index();
            $table->string('phone_number', 32)->index();
            $table->string('voice', 64);
            $table->json('supported_languages');
            $table->string('direction', 16)->default('outbound')->index();
            $table->string('call_type', 16)->default('sip')->index();
            $table->string('status', 16)->default('active')->index();
            $table->boolean('call_transfer_enabled')->default(false);
            $table->string('transfer_phone_number', 32)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agents');
    }
};
