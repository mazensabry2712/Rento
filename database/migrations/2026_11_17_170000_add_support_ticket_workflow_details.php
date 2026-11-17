<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('support_tickets')) {
            Schema::table('support_tickets', function (Blueprint $table): void {
                if (! Schema::hasColumn('support_tickets', 'category')) {
                    $table->string('category', 40)->default('general');
                }

                if (! Schema::hasColumn('support_tickets', 'priority')) {
                    $table->string('priority', 20)->default('normal');
                }
            });
        }

        if (! Schema::hasTable('support_ticket_attachments')) {
            Schema::create('support_ticket_attachments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
                $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('disk', 32)->default('local');
                $table->string('storage_path', 1024);
                $table->string('original_name', 255);
                $table->string('mime_type', 120);
                $table->unsignedBigInteger('size_bytes');
                $table->timestamps();
                $table->index(['support_ticket_id', 'created_at'], 'support_ticket_attachments_ticket_created_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_attachments');

        if (Schema::hasTable('support_tickets')) {
            Schema::table('support_tickets', function (Blueprint $table): void {
                $columns = [];

                if (Schema::hasColumn('support_tickets', 'priority')) {
                    $columns[] = 'priority';
                }

                if (Schema::hasColumn('support_tickets', 'category')) {
                    $columns[] = 'category';
                }

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
