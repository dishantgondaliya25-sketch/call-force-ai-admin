<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('email')->index();
            $table->string('phone_number', 32)->index();
            $table->string('status', 16)->default('active')->index();
            $table->boolean('sms_enabled')->default(false)->index();
            $table->boolean('call_transfer_enabled')->default(false)->index();
            $table->boolean('caller_memory_enabled')->default(false)->index();
            $table->decimal('wallet_balance', 14, 2)->default(0);
            $table->unsignedSmallInteger('concurrency_limit')->default(5);
            $table->timestamps();
            $table->softDeletes()->index();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
