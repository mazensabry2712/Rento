<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_documents')
            && ! Schema::hasColumn('user_documents', 'checksum_sha256')) {
            Schema::table('user_documents', function (Blueprint $table): void {
                $table->string('checksum_sha256', 64)->nullable();
            });
        }

        if (Schema::hasTable('support_ticket_attachments')
            && ! Schema::hasColumn('support_ticket_attachments', 'checksum_sha256')) {
            Schema::table('support_ticket_attachments', function (Blueprint $table): void {
                $table->string('checksum_sha256', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('support_ticket_attachments')
            && Schema::hasColumn('support_ticket_attachments', 'checksum_sha256')) {
            Schema::table('support_ticket_attachments', function (Blueprint $table): void {
                $table->dropColumn('checksum_sha256');
            });
        }

        if (Schema::hasTable('user_documents')
            && Schema::hasColumn('user_documents', 'checksum_sha256')) {
            Schema::table('user_documents', function (Blueprint $table): void {
                $table->dropColumn('checksum_sha256');
            });
        }
    }
};
