<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C68: a refund or a chargeback reached nothing. Stripe names the payment in
 * those events by its PaymentIntent, which no order kept; and an order had
 * nowhere to say how much went back, or that the buyer's bank disputes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // The PaymentIntent of the Stripe session that paid the order:
            // what a refund or a dispute names.
            $table->string('stripe_payment_intent')->nullable()->unique()->after('stripe_session_id');
            // Cents given back: Stripe's running total, or the whole amount.
            $table->unsignedInteger('refunded_c')->default(0)->after('paid_at');
            // When the order was refunded in full and closed its access.
            $table->timestamp('refunded_at')->nullable()->after('refunded_c');
            // While the buyer's bank disputes the payment.
            $table->timestamp('disputed_at')->nullable()->after('refunded_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['stripe_payment_intent']);
            $table->dropColumn(['stripe_payment_intent', 'refunded_c', 'refunded_at', 'disputed_at']);
        });
    }
};
