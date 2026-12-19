<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('topup_payments', 'error_message')) {
            Schema::table('topup_payments', function (Blueprint $table) {
                $table->text('error_message')->nullable()->after('provider_response');
            });
        }

        DB::table('students')->update(['daily_limit' => 10000]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('topup_payments', 'error_message')) {
            Schema::table('topup_payments', function (Blueprint $table) {
                $table->dropColumn('error_message');
            });
        }
    }
};
