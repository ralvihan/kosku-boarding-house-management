<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $createdTenancies = false;
        $createdReviews = false;

        if (! Schema::hasTable('campuses')) {
            Schema::create('campuses', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('city', 100);
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->unique(['name', 'city']);
            });
        }

        if (! Schema::hasTable('kos')) {
            Schema::create('kos', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('slug', 160)->unique();
                $table->text('description')->nullable();
                $table->string('address');
                $table->string('city', 100);
                $table->string('district', 100)->nullable();
                $table->string('village')->nullable();
                $table->string('postal_code')->nullable();
                $table->text('rental_periods')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->enum('gender_type', ['putra', 'putri', 'campur'])->default('campur');
                $table->text('rules')->nullable();
                $table->text('facilities')->nullable();
                $table->string('contact_phone', 20)->nullable();
                $table->enum('status', ['draft', 'pending', 'verified', 'suspended', 'rejected', 'inactive'])->default('draft');
                $table->string('status_note', 255)->nullable();
                $table->timestamp('suspended_at')->nullable();
                $table->timestamp('deactivation_requested_at')->nullable();
                $table->string('deactivation_reason', 255)->nullable();
                $table->boolean('is_listed')->default(false);
                $table->boolean('is_featured')->default(false);
                $table->timestamps();
                $table->index(['status', 'is_listed', 'city', 'gender_type']);
                $table->index(['status', 'is_listed', 'is_featured', 'updated_at']);
            });
        }

        if (! Schema::hasTable('room_types')) {
            Schema::create('room_types', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kos_id')->constrained('kos')->cascadeOnDelete();
                $table->string('name', 100);
                $table->unsignedBigInteger('price_monthly');
                $table->unsignedBigInteger('price_daily')->nullable();
                $table->unsignedBigInteger('price_weekly')->nullable();
                $table->unsignedBigInteger('price_yearly')->nullable();
                $table->decimal('size_m2', 5, 1)->nullable();
                $table->text('description')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['id', 'kos_id']);
                $table->index(['kos_id', 'price_monthly']);
            });
        }

        if (! Schema::hasTable('rooms')) {
            Schema::create('rooms', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kos_id');
                $table->unsignedBigInteger('room_type_id');
                $table->string('number', 20);
                $table->tinyInteger('floor')->nullable();
                $table->enum('status', ['available', 'occupied', 'maintenance'])->default('available');
                $table->timestamp('created_at')->nullable();
                $table->unique(['id', 'kos_id']);
                $table->unique(['kos_id', 'number']);
                $table->index(['kos_id', 'status']);
                $table->foreign('kos_id')->references('id')->on('kos')->cascadeOnDelete();
                $table->foreign(['room_type_id', 'kos_id'])->references(['id', 'kos_id'])->on('room_types');
            });
        }

        if (! Schema::hasTable('tenancies')) {
            Schema::create('tenancies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kos_id');
                $table->unsignedBigInteger('room_id');
                $table->foreignId('user_id')->constrained('users');
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->enum('lease_type', ['monthly', 'fixed'])->default('monthly');
                $table->unsignedTinyInteger('due_day')->default(1);
                $table->unsignedBigInteger('monthly_price');
                $table->string('billing_cycle')->default('monthly');
                $table->unsignedBigInteger('deposit_amount')->default(0);
                $table->enum('deposit_status', ['none', 'held', 'refunded', 'forfeited'])->default('none');
                $table->enum('status', ['pending', 'active', 'ended'])->default('pending');
                $table->boolean('directory_hidden')->default(false);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->unsignedBigInteger('active_room_id')
                    ->storedAs("CASE WHEN status = 'active' THEN room_id ELSE NULL END");
                $table->unique(['id', 'kos_id']);
                $table->unique('active_room_id');
                $table->index(['kos_id', 'status']);
                $table->index('user_id');
                $table->foreign('kos_id')->references('id')->on('kos')->cascadeOnDelete();
                $table->foreign(['room_id', 'kos_id'])->references(['id', 'kos_id'])->on('rooms');
            });
            $createdTenancies = true;
        }

        if (! Schema::hasTable('reviews')) {
            Schema::create('reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kos_id');
                $table->unsignedBigInteger('tenancy_id')->unique();
                $table->unsignedTinyInteger('rating');
                $table->text('comment')->nullable();
                $table->boolean('is_visible')->default(true);
                $table->boolean('author_hidden')->default(true);
                $table->boolean('avatar_hidden')->default(true);
                $table->text('owner_reply')->nullable();
                $table->dateTime('owner_reply_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['kos_id', 'is_visible']);
                $table->foreign('kos_id')->references('id')->on('kos')->cascadeOnDelete();
                $table->foreign(['tenancy_id', 'kos_id'])->references(['id', 'kos_id'])->on('tenancies');
            });
            $createdReviews = true;
        }

        if (! Schema::hasTable('kos_photos')) {
            Schema::create('kos_photos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kos_id')->constrained('kos')->cascadeOnDelete();
                $table->unsignedBigInteger('room_type_id')->nullable();
                $table->string('url', 500)->nullable();
                $table->string('file_name', 64)->nullable();
                $table->smallInteger('sort_order')->default(0);
                $table->timestamp('created_at')->nullable();
                $table->foreign('room_type_id')->references('id')->on('room_types')->nullOnDelete();
                $table->index(['kos_id', 'sort_order']);
            });
        }

        if (! Schema::hasTable('kos_promotions')) {
            Schema::create('kos_promotions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kos_id');
                $table->unsignedBigInteger('owner_id');
                $table->unsignedBigInteger('amount');
                $table->unsignedSmallInteger('duration_days');
                $table->string('proof_file', 64);
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->string('admin_note', 500)->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('decided_at')->nullable();
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->index(['kos_id', 'status', 'expires_at']);
                $table->index(['status', 'created_at']);
                $table->index(['owner_id', 'created_at']);
            });
        }

        if (DB::getDriverName() === 'mysql' && $createdTenancies) {
            DB::statement('ALTER TABLE tenancies ADD CONSTRAINT chk_due_day CHECK (due_day BETWEEN 1 AND 28)');
        }

        if (DB::getDriverName() === 'mysql' && $createdReviews) {
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5)');
        }
    }

    public function down(): void
    {
        // These tables may already contain the legacy application's production data.
    }
};
