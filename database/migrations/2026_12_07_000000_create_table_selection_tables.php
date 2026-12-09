<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_table_attributes', function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('location_id')->index();
            $table->string('name');
            $table->string('icon')->nullable();
            $table->integer('priority')->default(0);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('dining_table_attribute_values', function(Blueprint $table): void {
            $table->unsignedBigInteger('dining_table_id');
            $table->unsignedBigInteger('dining_table_attribute_id');
            $table->unique(['dining_table_id', 'dining_table_attribute_id'], 'dining_table_attribute_values_unique');
            $table->index('dining_table_attribute_id', 'idx_dining_table_attribute_values_attribute');
        });

        Schema::create('dining_area_items', function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dining_area_id')->index();
            $table->string('name');
            $table->string('type', 32)->default('other');
            $table->string('shape', 32)->default('rectangle');
            $table->integer('width')->default(120);
            $table->integer('height')->default(60);
            $table->text('layout')->nullable();
            $table->timestamps();
        });

        Schema::table('dining_tables', function(Blueprint $table): void {
            $table->boolean('is_selectable')->default(false)->after('is_enabled');
        });

        Schema::create('reservation_table_holds', function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('dining_table_id');
            $table->string('token', 128);
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->integer('guest_num')->default(1);
            $table->dateTime('expires_at');
            $table->timestamps();

            $table->index(['dining_table_id', 'expires_at'], 'idx_reservation_table_holds_table_expiry');
            $table->index(['location_id', 'expires_at'], 'idx_reservation_table_holds_location_expiry');
            $table->index('token', 'idx_reservation_table_holds_token');
        });
    }
};
