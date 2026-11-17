<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'guardian_phone')) {
                $table->string('guardian_phone', 32)->nullable();
            }
            if (! Schema::hasColumn('users', 'secondary_phone')) {
                $table->string('secondary_phone', 32)->nullable();
            }
            if (! Schema::hasColumn('users', 'identity_verification_status')) {
                $table->string('identity_verification_status', 24)->default('not_submitted');
            }
        });

        Schema::table('student_profiles', function (Blueprint $table): void {
            if (! Schema::hasColumn('student_profiles', 'university')) {
                $table->string('university', 255)->nullable();
            }
            if (! Schema::hasColumn('student_profiles', 'academic_year')) {
                $table->string('academic_year', 50)->nullable();
            }
        });

        Schema::table('properties', function (Blueprint $table): void {
            if (! Schema::hasColumn('properties', 'deposit_is_offer')) {
                $table->boolean('deposit_is_offer')->default(false);
            }
            if (! Schema::hasColumn('properties', 'is_hidden')) {
                $table->boolean('is_hidden')->default(false)->index();
            }
        });

        if (Schema::hasTable('properties') && Schema::hasColumn('properties', 'deposit_amount')) {
            DB::table('properties')
                ->whereNotNull('deposit_amount')
                ->where(function ($query): void {
                    $query->whereColumn('deposit_amount', '!=', 'monthly_price')
                        ->orWhereNotNull('deposit_terms');
                })
                ->update(['deposit_is_offer' => true]);
        }

        if (Schema::hasTable('properties') && Schema::hasColumn('properties', 'deposit_amount')) {
            DB::table('properties')
                ->whereNull('deposit_amount')
                ->update([
                    'deposit_amount' => DB::raw('monthly_price'),
                    'deposit_is_offer' => false,
                ]);
        }

        if (! Schema::hasTable('property_rooms')) {
            Schema::create('property_rooms', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('property_id')->constrained()->cascadeOnDelete();
                $table->string('name', 120);
                $table->decimal('monthly_price', 12, 2);
                $table->string('pricing_unit', 16)->default('bed');
                $table->unsignedSmallInteger('beds_count')->default(1);
                $table->boolean('has_window')->default(false);
                $table->boolean('has_balcony')->default(false);
                $table->boolean('has_ac')->default(false);
                $table->boolean('has_fan')->default(false);
                $table->boolean('has_private_bathroom')->default(false);
                $table->boolean('has_desk')->default(false);
                $table->boolean('has_wardrobe')->default(false);
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['property_id', 'is_active']);
            });
        }

        Schema::table('bookings', function (Blueprint $table): void {
            if (! Schema::hasColumn('bookings', 'room_id')) {
                $table->foreignId('room_id')->nullable()->constrained('property_rooms')->nullOnDelete();
            }
            if (! Schema::hasColumn('bookings', 'beds_count')) {
                $table->unsignedSmallInteger('beds_count')->default(1);
            }
            if (! Schema::hasColumn('bookings', 'rent_snapshot')) {
                $table->json('rent_snapshot')->nullable();
            }
        });

        Schema::table('property_photos', function (Blueprint $table): void {
            if (! Schema::hasColumn('property_photos', 'room_id')) {
                $table->foreignId('room_id')->nullable()->constrained('property_rooms')->nullOnDelete();
            }
            if (! Schema::hasColumn('property_photos', 'space_label')) {
                $table->string('space_label', 120)->nullable();
            }
        });

        if (! Schema::hasTable('user_social_accounts')) {
            Schema::create('user_social_accounts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('provider', 30);
                $table->string('provider_user_id', 191);
                $table->string('email')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'provider_user_id'], 'user_social_provider_subject_unique');
                $table->unique(['user_id', 'provider'], 'user_social_user_provider_unique');
            });
        }

        if (! Schema::hasTable('google_onboarding_sessions')) {
            Schema::create('google_onboarding_sessions', function (Blueprint $table): void {
                $table->id();
                $table->string('token_hash', 64)->unique();
                $table->string('google_subject', 191);
                $table->string('email')->index();
                $table->string('full_name');
                $table->timestamp('expires_at')->index();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_tickets')) {
            Schema::create('support_tickets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name', 150);
                $table->string('email', 191)->nullable();
                $table->string('phone', 32)->nullable();
                $table->string('subject', 180);
                $table->text('message');
                $table->string('status', 24)->default('open')->index();
                $table->text('admin_reply')->nullable();
                $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('replied_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
                $table->string('provider', 30)->default('kashier');
                $table->string('purpose', 60);
                $table->string('status', 30)->default('initiated')->index();
                $table->decimal('base_amount', 12, 2);
                $table->decimal('discount_amount', 12, 2)->default(0);
                $table->decimal('amount', 12, 2);
                $table->decimal('refunded_amount', 12, 2)->default(0);
                $table->string('currency', 3)->default('EGP');
                $table->string('mode', 10)->default('test');
                $table->string('merchant_order_id', 80)->unique();
                $table->string('provider_session_id', 120)->nullable()->unique();
                $table->string('provider_order_id', 120)->nullable()->index();
                $table->string('transaction_id', 120)->nullable()->index();
                $table->string('payment_method', 40)->nullable();
                $table->string('provider_status', 40)->nullable();
                $table->string('checkout_url', 2048)->nullable();
                $table->json('provider_metadata')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'purpose', 'created_at']);
            });
        }


        if (! Schema::hasTable('broker_commission_offers')) {
            Schema::create('broker_commission_offers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('broker_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
                $table->decimal('offered_percentage', 5, 2);
                $table->text('terms')->nullable();
                $table->string('review_status', 24)->default('pending')->index();
                $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_notes')->nullable();
                $table->timestamps();
                $table->index(['broker_user_id', 'review_status']);
            });
        }

        if (! Schema::hasTable('kashier_webhook_events')) {
            Schema::create('kashier_webhook_events', function (Blueprint $table): void {
                $table->id();
                $table->string('event_fingerprint', 64)->unique();
                $table->string('event_type', 40)->nullable();
                $table->string('merchant_order_id', 80)->nullable()->index();
                $table->json('payload');
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kashier_webhook_events');
        Schema::dropIfExists('broker_commission_offers');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('google_onboarding_sessions');
        Schema::dropIfExists('user_social_accounts');

        Schema::table('property_photos', function (Blueprint $table): void {
            if (Schema::hasColumn('property_photos', 'space_label')) {
                $table->dropColumn('space_label');
            }
            if (Schema::hasColumn('property_photos', 'room_id')) {
                $table->dropConstrainedForeignId('room_id');
            }
        });
        Schema::table('bookings', function (Blueprint $table): void {
            if (Schema::hasColumn('bookings', 'room_id')) {
                $table->dropConstrainedForeignId('room_id');
            }
            if (Schema::hasColumn('bookings', 'beds_count')) {
                $table->dropColumn('beds_count');
            }
            if (Schema::hasColumn('bookings', 'rent_snapshot')) {
                $table->dropColumn('rent_snapshot');
            }
        });
        Schema::dropIfExists('property_rooms');

        Schema::table('properties', function (Blueprint $table): void {
            if (Schema::hasColumn('properties', 'is_hidden')) {
                $table->dropIndex(['is_hidden']);
                $table->dropColumn('is_hidden');
            }
            if (Schema::hasColumn('properties', 'deposit_is_offer')) {
                $table->dropColumn('deposit_is_offer');
            }
        });
        Schema::table('student_profiles', function (Blueprint $table): void {
            if (Schema::hasColumn('student_profiles', 'academic_year')) {
                $table->dropColumn('academic_year');
            }
            if (Schema::hasColumn('student_profiles', 'university')) {
                $table->dropColumn('university');
            }
        });
        Schema::table('users', function (Blueprint $table): void {
            foreach (['identity_verification_status', 'secondary_phone', 'guardian_phone'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
