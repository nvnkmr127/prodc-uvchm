<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parent_contacts', function (Blueprint $table) {
            $table->string('primary_phone_hash', 64)->nullable()->index()->after('primary_phone');
        });
    }

    public function down(): void
    {
        Schema::table('parent_contacts', function (Blueprint $table) {
            $table->dropIndex(['primary_phone_hash']);
            $table->dropColumn('primary_phone_hash');
        });
    }
};
