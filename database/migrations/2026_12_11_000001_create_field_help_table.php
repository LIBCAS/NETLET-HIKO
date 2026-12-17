<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection(config('tenancy.database.central_connection'))->create('field_help', function (Blueprint $table) {
            $table->id();
            $table->string('field_key', 160)->unique();
            $table->text('content_cs')->nullable();
            $table->text('content_en')->nullable();
            // Users belong to different tenant tables, so these are snapshots, not foreign keys.
            $table->unsignedBigInteger('updated_by_user_id');
            $table->string('updated_by_user_name');
            $table->string('updated_by_tenant_id');
            $table->string('updated_by_tenant_name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('tenancy.database.central_connection'))->dropIfExists('field_help');
    }
};
