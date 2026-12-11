<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumption_records', function (Blueprint $table): void {
            $table->string('customer_signature_path', 255)
                ->nullable()
                ->comment('客户电子签名图片路径')
                ->after('treatment_content');
        });
    }

    public function down(): void
    {
        Schema::table('consumption_records', function (Blueprint $table): void {
            $table->dropColumn('customer_signature_path');
        });
    }
};
