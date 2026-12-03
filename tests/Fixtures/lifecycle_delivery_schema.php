<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->integer('keystage_id')->nullable();
            $table->integer('logistics_location_id')->nullable();
            $table->integer('package_qty')->nullable();
            $table->string('dr_no')->nullable();
            $table->string('status')->nullable();
            $table->date('delivered_date')->nullable();
            $table->date('accepted_date')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('delivery_billing_records', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('delivery_id')->unique();
            $table->string('status');
            $table->integer('invoice_id')->nullable();
            $table->integer('billing_batch_id')->nullable();
            $table->decimal('billing_amount', 15, 2)->nullable();
            $table->dateTime('confirmed_billed_at')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('logistics_location', function (Blueprint $table): void {
            $table->increments('logistics_location_id');
            $table->integer('logistics_id')->nullable();
            $table->integer('warehouse_id')->nullable();
            $table->string('region')->nullable();
            $table->decimal('latitude')->nullable();
            $table->decimal('longitude')->nullable();
        });

        Schema::create('package', function (Blueprint $table): void {
            $table->increments('package_id');
            $table->integer('package_num')->nullable();
            $table->integer('keystage_id')->nullable();
            $table->integer('lot_id')->nullable();
            $table->decimal('length')->nullable();
            $table->decimal('width')->nullable();
            $table->decimal('height')->nullable();
        });

        Schema::create('package_status', function (Blueprint $table): void {
            $table->increments('package_status_id');
            $table->integer('delivery_id')->nullable();
            $table->integer('package_id')->nullable();
            $table->string('status')->nullable();
            $table->string('remarks')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->integer('delivered_by')->nullable();
            $table->string('receiver_name')->nullable();
            $table->decimal('latitude')->nullable();
            $table->decimal('longitude')->nullable();
            $table->integer('accuracy')->nullable();
        });
    }
};
