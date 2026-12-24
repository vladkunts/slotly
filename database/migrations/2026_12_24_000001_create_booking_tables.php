<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->unique()->constrained('users');
            $table->string('name', 150)->nullable();
            $table->string('slug', 32)->unique();
            $table->string('timezone', 64);
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE businesses ADD CONSTRAINT businesses_capacity_check CHECK (capacity BETWEEN 1 AND 100)');

        Schema::create('working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained();
            $table->unsignedTinyInteger('weekday');
            $table->unsignedSmallInteger('start_minute');
            $table->unsignedSmallInteger('end_minute');
            $table->timestampsTz();
            $table->unique(['business_id', 'weekday']);
        });
        DB::statement('ALTER TABLE working_hours ADD CONSTRAINT working_hours_weekday_check CHECK (weekday BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE working_hours ADD CONSTRAINT working_hours_interval_check CHECK (start_minute >= 0 AND end_minute <= 1440 AND end_minute >= start_minute + 60)');

        Schema::create('slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained();
            $table->timestampTz('starts_at');
            $table->unsignedSmallInteger('capacity');
            $table->boolean('is_open')->default(true);
            $table->timestampsTz();
            $table->unique(['business_id', 'starts_at']);
        });
        DB::statement('ALTER TABLE slots ADD CONSTRAINT slots_capacity_check CHECK (capacity >= 1)');

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('slot_id')->constrained();
            $table->foreignId('user_id')->index()->constrained();
            $table->string('status', 16);
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_status_check CHECK (status IN ('confirmed', 'cancelled'))");
        DB::statement("CREATE UNIQUE INDEX bookings_active_unique ON bookings (slot_id, user_id) WHERE status = 'confirmed'");

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('booking_id')->constrained();
            $table->string('event', 64);
            $table->jsonb('payload');
            $table->string('status', 16);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at');
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->text('last_error')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampsTz();
            $table->unique(['booking_id', 'event']);
        });
        DB::statement("ALTER TABLE webhook_deliveries ADD CONSTRAINT webhook_deliveries_status_check CHECK (status IN ('pending', 'delivered', 'failed'))");
        DB::statement("CREATE INDEX webhook_deliveries_due_index ON webhook_deliveries (next_attempt_at) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('slots');
        Schema::dropIfExists('working_hours');
        Schema::dropIfExists('businesses');
    }
};
