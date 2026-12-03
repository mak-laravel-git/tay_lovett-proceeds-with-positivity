<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit trail for withdrawal review: who acted and when, plus the rejection reason shown to the user.
     */
    public function up(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->after('external_reference')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('reviewed_by');
            $table->timestamp('paid_at')->nullable()->after('approved_at');
            $table->timestamp('rejected_at')->nullable()->after('paid_at');
            $table->string('rejection_reason')->nullable()->after('rejected_at');
        });
    }

    public function down(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['approved_at', 'paid_at', 'rejected_at', 'rejection_reason']);
        });
    }
};
