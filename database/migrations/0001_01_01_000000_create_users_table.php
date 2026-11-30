<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->unique();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('email')->nullable()->unique();
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->date('birthday')->nullable();
            $table->string('gender')->nullable();
            $table->boolean('interested_in_men')->default(false);
            $table->boolean('interested_in_women')->default(false);
            $table->boolean('interested_in_nonbinary')->default(false);
            $table->string('home_dzongkhag')->nullable();
            $table->string('purpose')->nullable();
            $table->string('qualification')->nullable();
            $table->json('languages')->nullable();
            $table->text('bio')->nullable();
            $table->unsignedTinyInteger('preferred_age_min')->default(18);
            $table->unsignedTinyInteger('preferred_age_max')->default(40);
            $table->json('preferred_dzongkhags')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('onboarded_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'gender', 'home_dzongkhag', 'birthday']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
