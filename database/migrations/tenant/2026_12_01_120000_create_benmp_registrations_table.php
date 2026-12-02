<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BENMP Partner Registration, the same six questions as Poimen's BENMP forms
 * (plus the gathering service when the tenant lists them). One row per
 * registration from the public /benmp form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('benmp_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('gathering_service')->nullable()->index();
            $table->string('full_name');
            // 'existing' (Already a partner) or 'new' (New partner).
            $table->string('partner_status', 16)->index();
            $table->string('telephone_number', 40);
            $table->string('whatsapp_number', 40);
            $table->decimal('monthly_amount', 12, 2);
            // 'Bank' or 'Cash'.
            $table->string('mode_of_payment', 16);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('benmp_registrations');
    }
};
