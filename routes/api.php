<?php

use App\Http\Controllers\Api\V1\AdminActivityLogController;
use App\Http\Controllers\Api\V1\AdminBookingController;
use App\Http\Controllers\Api\V1\AdminBrokerCommissionOfferController;
use App\Http\Controllers\Api\V1\AdminCommissionController;
use App\Http\Controllers\Api\V1\AdminContactSettingsController;
use App\Http\Controllers\Api\V1\AdminContentController;
use App\Http\Controllers\Api\V1\AdminFirebaseController;
use App\Http\Controllers\Api\V1\AdminIdentityDocumentController;
use App\Http\Controllers\Api\V1\AdminIntegrationsController;
use App\Http\Controllers\Api\V1\AdminPaymentController;
use App\Http\Controllers\Api\V1\AdminPropertyModerationController;
use App\Http\Controllers\Api\V1\AdminRentalController;
use App\Http\Controllers\Api\V1\AdminReviewController;
use App\Http\Controllers\Api\V1\AdminStudentVerificationController;
use App\Http\Controllers\Api\V1\AdminSupportTicketController;
use App\Http\Controllers\Api\V1\AdminUserModerationController;
use App\Http\Controllers\Api\V1\AdminViewingController;
use App\Http\Controllers\Api\V1\AmenityController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\BrokerCommissionOfferController;
use App\Http\Controllers\Api\V1\ChangePasswordController;
use App\Http\Controllers\Api\V1\CommissionPolicyController;
use App\Http\Controllers\Api\V1\CompanyAuditController;
use App\Http\Controllers\Api\V1\CompanyAuthController;
use App\Http\Controllers\Api\V1\CompanyBookingController;
use App\Http\Controllers\Api\V1\CompanyPropertyController;
use App\Http\Controllers\Api\V1\CompanyPropertyRoomController;
use App\Http\Controllers\Api\V1\CompanySettingsController;
use App\Http\Controllers\Api\V1\CompanyStaffController;
use App\Http\Controllers\Api\V1\FavoriteController;
use App\Http\Controllers\Api\V1\GoogleAuthController;
use App\Http\Controllers\Api\V1\IdentityDocumentController;
use App\Http\Controllers\Api\V1\LookupController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OwnerBookingController;
use App\Http\Controllers\Api\V1\OwnerDashboardController;
use App\Http\Controllers\Api\V1\OwnerPropertyController;
use App\Http\Controllers\Api\V1\OwnerPropertyRoomController;
use App\Http\Controllers\Api\V1\OwnerViewingController;
use App\Http\Controllers\Api\V1\PasswordResetOtpController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PlatformAuditController;
use App\Http\Controllers\Api\V1\PlatformCompanyController;
use App\Http\Controllers\Api\V1\PlatformStaffController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PropertyPhotoController;
use App\Http\Controllers\Api\V1\PropertyReportController;
use App\Http\Controllers\Api\V1\PublicContactController;
use App\Http\Controllers\Api\V1\PublicPropertyController;
use App\Http\Controllers\Api\V1\RentalController;
use App\Http\Controllers\Api\V1\RentalHandoverController;
use App\Http\Controllers\Api\V1\RentalLifecycleController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\StudentVerificationController;
use App\Http\Controllers\Api\V1\SupportTicketController;
use App\Http\Controllers\Api\V1\ViewingController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/lookups/governorates', [LookupController::class, 'governorates'])->name('lookups.governorates');
    Route::get('/lookups/cities', [LookupController::class, 'cities'])->name('lookups.cities');
    Route::get('/lookups/colleges', [LookupController::class, 'colleges'])->name('lookups.colleges');
    Route::get('/lookups/universities', [LookupController::class, 'universities'])->name('lookups.universities');
    Route::get('/lookups/academic-years', [LookupController::class, 'academicYears'])->name('lookups.academic-years');
    Route::get('/amenities', [AmenityController::class, 'index'])->name('amenities.index');
    Route::get('/content', [AdminContentController::class, 'publicIndex'])->name('content.index');
    Route::get('/contact', [PublicContactController::class, 'show'])->name('contact.show');
    Route::get('/commission-policy', [CommissionPolicyController::class, 'show'])->name('commission-policy.show');
    Route::post('/support/tickets', [SupportTicketController::class, 'store'])->middleware('throttle:3,1')->name('support.tickets.store');
    Route::post('/webhooks/kashier', [PaymentController::class, 'webhook'])->middleware('throttle:120,1')->name('webhooks.kashier');
    Route::post('/auth/google', [GoogleAuthController::class, 'start'])->middleware('throttle:10,1')->name('auth.google');
    Route::post('/auth/google/complete', [GoogleAuthController::class, 'complete'])->middleware('throttle:10,1')->name('auth.google.complete');
    Route::get('/users/{user}/avatar', [ProfileController::class, 'avatar'])
        ->whereNumber('user')->name('users.avatar');

    Route::get('/properties', [PublicPropertyController::class, 'search'])
        ->middleware('throttle:60,1')->name('properties.search');
    Route::get('/properties/{id}', [PublicPropertyController::class, 'show'])
        ->whereNumber('id')->middleware('throttle:60,1')->name('properties.show');
    Route::get('/properties/{property}/viewing-slots', [ViewingController::class, 'publicSlots'])
        ->whereNumber('property')->middleware('throttle:60,1')->name('properties.viewing-slots.index');
    Route::get('/properties/{property}/reviews', [ReviewController::class, 'index'])
        ->whereNumber('property')->middleware('throttle:60,1')->name('properties.reviews.index');
    Route::get('/properties/{slug}/photos/{photo}', [PropertyPhotoController::class, 'publicPhoto'])
        ->whereNumber('photo')->middleware('throttle:120,1')->name('properties.photos.show');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/profile/verification-document', [StudentVerificationController::class, 'store'])
            ->middleware('throttle:5,1')->name('profile.verification-document.store');
        Route::post('/profile/identity-document', [IdentityDocumentController::class, 'store'])
            ->middleware('throttle:5,1')->name('profile.identity-document.store');
    });

    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function (): void {
        Route::post('/register', 'register')->middleware('throttle:5,1')->name('register');
        Route::post('/login', 'login')->middleware('throttle:5,1')->name('login');

        Route::middleware(['auth:sanctum', 'account.approved'])->group(function (): void {
            Route::post('/logout', 'logout')->name('logout');
            Route::get('/me', 'me')->name('me');
        });
    });

    Route::prefix('auth/password')->name('auth.password.')->controller(PasswordResetOtpController::class)->group(function (): void {
        Route::post('/forgot', 'forgot')->middleware('throttle:5,1')->name('forgot');
        Route::post('/verify-otp', 'verify')->middleware('throttle:10,1')->name('verify-otp');
        Route::post('/reset', 'reset')->middleware('throttle:5,1')->name('reset');
    });

    Route::middleware(['auth:sanctum', 'account.approved'])->group(function (): void {
        Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::patch('/read-all', 'markAllRead')->name('read-all');
            Route::patch('/{notification}/read', 'markRead')->name('read');
        });

        Route::post('/auth/password/change', ChangePasswordController::class)->middleware('throttle:5,1')->name('auth.password.change');
        Route::post('/profile/change-password', ChangePasswordController::class)->middleware('throttle:5,1')->name('profile.password.change');
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::get('/support/tickets', [SupportTicketController::class, 'index'])->name('support.tickets.index');
        Route::get('/support/tickets/{ticket}/attachments/{attachment}', [SupportTicketController::class, 'downloadAttachment'])
            ->whereNumber('ticket')->whereNumber('attachment')->name('support.tickets.attachments.download');
        Route::get('/support/tickets/{ticket}', [SupportTicketController::class, 'show'])->whereNumber('ticket')->name('support.tickets.show');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle:10,1')->name('profile.avatar.update');
        Route::post('/auth/google/link', [GoogleAuthController::class, 'link'])->middleware('throttle:5,1')->name('auth.google.link');
        Route::get('/payments/methods', [PaymentController::class, 'methods'])->middleware('throttle:20,1')->name('payments.methods');
        Route::post('/payments/checkout-sessions', [PaymentController::class, 'createCheckoutSession'])->middleware('throttle:5,1')->name('payments.checkout-sessions.store');
        Route::get('/payments/{payment}', [PaymentController::class, 'show'])->whereNumber('payment')->name('payments.show');

        Route::middleware('role:student,tenant,owner,broker')
            ->prefix('rentals')->name('rentals.')->controller(RentalController::class)
            ->group(function (): void {
                Route::get('/', 'tenantIndex')->name('index');
                Route::get('/{rental}', 'tenantShow')->whereNumber('rental')->name('show');
                Route::post('/{rental}/confirm', 'confirm')->whereNumber('rental')->name('confirm');
                Route::post('/{rental}/decline', 'decline')->whereNumber('rental')->name('decline');
                Route::post('/{rental}/cancellation-requests', [RentalLifecycleController::class, 'requestCancellation'])
                    ->whereNumber('rental')->middleware('throttle:5,1')->name('cancellation-requests.store');
                Route::post('/{rental}/cancellation-requests/{cancellationRequest}/accept', [RentalLifecycleController::class, 'acceptCancellation'])
                    ->whereNumber('rental')->whereNumber('cancellationRequest')->middleware('throttle:10,1')->name('cancellation-requests.accept');
                Route::post('/{rental}/cancellation-requests/{cancellationRequest}/decline', [RentalLifecycleController::class, 'declineCancellation'])
                    ->whereNumber('rental')->whereNumber('cancellationRequest')->middleware('throttle:10,1')->name('cancellation-requests.decline');
                Route::post('/{rental}/cancellation-requests/{cancellationRequest}/withdraw', [RentalLifecycleController::class, 'withdrawCancellation'])
                    ->whereNumber('rental')->whereNumber('cancellationRequest')->middleware('throttle:10,1')->name('cancellation-requests.withdraw');
                Route::post('/{rental}/renewal-requests', [RentalLifecycleController::class, 'requestRenewal'])
                    ->whereNumber('rental')->middleware('throttle:5,1')->name('renewal-requests.store');
                Route::post('/{rental}/renewal-requests/{renewalRequest}/accept', [RentalLifecycleController::class, 'acceptRenewal'])
                    ->whereNumber('rental')->whereNumber('renewalRequest')->middleware('throttle:10,1')->name('renewal-requests.accept');
                Route::post('/{rental}/renewal-requests/{renewalRequest}/decline', [RentalLifecycleController::class, 'declineRenewal'])
                    ->whereNumber('rental')->whereNumber('renewalRequest')->middleware('throttle:10,1')->name('renewal-requests.decline');
                Route::post('/{rental}/renewal-requests/{renewalRequest}/withdraw', [RentalLifecycleController::class, 'withdrawRenewal'])
                    ->whereNumber('rental')->whereNumber('renewalRequest')->middleware('throttle:10,1')->name('renewal-requests.withdraw');
                Route::post('/{rental}/handovers/{type}', [RentalHandoverController::class, 'store'])
                    ->whereNumber('rental')->where('type', 'check-in|check-out')->middleware('throttle:10,1')->name('handovers.store');
                Route::post('/{rental}/handovers/{handover}/confirm', [RentalHandoverController::class, 'confirm'])
                    ->whereNumber('rental')->whereNumber('handover')->middleware('throttle:20,1')->name('handovers.confirm');
                Route::post('/{rental}/handovers/{handover}/dispute', [RentalHandoverController::class, 'dispute'])
                    ->whereNumber('rental')->whereNumber('handover')->middleware('throttle:10,1')->name('handovers.dispute');
                Route::patch('/{rental}/handovers/{handover}', [RentalHandoverController::class, 'revise'])
                    ->whereNumber('rental')->whereNumber('handover')->name('handovers.revise');
                Route::post('/{rental}/handovers/{handover}/attachments', [RentalHandoverController::class, 'uploadAttachments'])
                    ->whereNumber('rental')->whereNumber('handover')->middleware('throttle:10,1')->name('handovers.attachments.store');
                Route::get('/{rental}/handovers/{handover}/attachments/{attachment}', [RentalHandoverController::class, 'downloadAttachment'])
                    ->whereNumber('rental')->whereNumber('handover')->whereNumber('attachment')->name('handovers.attachments.download');
            });
    });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:student,tenant,owner,broker'])
        ->post('/properties/{property}/reports', [PropertyReportController::class, 'store'])
        ->whereNumber('property')->middleware('throttle:10,1')->name('properties.reports.store');

    Route::middleware(['auth:sanctum', 'account.approved', 'role:student,tenant,owner,broker'])
        ->prefix('favorites')->name('favorites.')->controller(FavoriteController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
            Route::delete('/{property}', 'destroy')->middleware('throttle:60,1')
                ->whereNumber('property')->name('destroy');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:student,tenant'])
        ->prefix('viewing-appointments')->name('viewing-appointments.')->controller(ViewingController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{appointment}', 'show')->whereNumber('appointment')->name('show');
            Route::post('/{appointment}/cancel', 'cancel')->whereNumber('appointment')->name('cancel');
            Route::post('/{appointment}/reschedules', 'reschedule')->whereNumber('appointment')->name('reschedules.store');
            Route::delete('/{appointment}/reschedules/{reschedule}', 'cancelReschedule')
                ->whereNumber('appointment')->whereNumber('reschedule')->name('reschedules.destroy');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:student,tenant'])
        ->post('/viewing-slots/{slot}/appointments', [ViewingController::class, 'store'])
        ->whereNumber('slot')->middleware('throttle:10,1')->name('viewing-slots.appointments.store');

    Route::middleware(['auth:sanctum', 'account.approved', 'role:student,tenant,owner,broker'])
        ->prefix('bookings')->name('bookings.')->controller(BookingController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
            Route::get('/{booking}', 'show')->whereNumber('booking')->name('show');
            Route::get('/{booking}/review', [ReviewController::class, 'bookingReview'])
                ->whereNumber('booking')->name('review.show');
            Route::post('/{booking}/review', [ReviewController::class, 'store'])
                ->whereNumber('booking')->middleware('throttle:10,1')->name('review.store');
            Route::delete('/{booking}', 'destroy')->whereNumber('booking')->name('destroy');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:owner,broker'])
        ->prefix('owner/dashboard')->name('owner.dashboard.')->controller(OwnerDashboardController::class)
        ->group(function (): void {
            Route::get('/', 'summary')->name('summary');
            Route::get('/properties', 'properties')->name('properties');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:broker'])
        ->prefix('broker/commission-offers')->name('broker.commission-offers.')
        ->controller(BrokerCommissionOfferController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:owner,broker'])
        ->prefix('owner/bookings')->name('owner.bookings.')->controller(OwnerBookingController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::patch('/{booking}/approve', 'approve')->whereNumber('booking')->name('approve');
            Route::patch('/{booking}/reject', 'reject')->whereNumber('booking')->name('reject');
            Route::post('/{booking}/rental', [RentalController::class, 'proposeForOwner'])
                ->whereNumber('booking')->name('rental.store');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:owner,broker'])
        ->prefix('owner')->name('owner.viewing.')->controller(OwnerViewingController::class)
        ->group(function (): void {
            Route::get('/viewing-slots', 'slotsIndex')->name('slots.index');
            Route::post('/properties/{property}/viewing-slots', 'slotsStore')->whereNumber('property')->name('slots.store');
            Route::patch('/viewing-slots/{slot}', 'slotsUpdate')->whereNumber('slot')->name('slots.update');
            Route::delete('/viewing-slots/{slot}', 'slotsClose')->whereNumber('slot')->name('slots.close');
            Route::get('/viewing-appointments', 'appointmentsIndex')->name('appointments.index');
            Route::post('/viewing-appointments/{appointment}/approve', 'approve')->whereNumber('appointment')->name('appointments.approve');
            Route::post('/viewing-appointments/{appointment}/reject', 'reject')->whereNumber('appointment')->name('appointments.reject');
            Route::post('/viewing-appointments/{appointment}/cancel', 'cancelAppointment')->whereNumber('appointment')->name('appointments.cancel');
            Route::post('/viewing-appointments/{appointment}/complete', 'complete')->whereNumber('appointment')->name('appointments.complete');
            Route::post('/viewing-appointments/{appointment}/reschedules/{reschedule}/approve', 'approveReschedule')
                ->whereNumber('appointment')->whereNumber('reschedule')->name('appointments.reschedules.approve');
            Route::post('/viewing-appointments/{appointment}/reschedules/{reschedule}/reject', 'rejectReschedule')
                ->whereNumber('appointment')->whereNumber('reschedule')->name('appointments.reschedules.reject');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:owner,broker'])
        ->prefix('owner/rentals')->name('owner.rentals.')->controller(RentalController::class)
        ->group(function (): void {
            Route::get('/', 'ownerIndex')->name('index');
            Route::patch('/{rental}/cancel', 'cancelPendingForOwner')
                ->whereNumber('rental')->name('cancel');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:owner,broker'])
        ->prefix('owner/properties')->name('owner.properties.')->controller(OwnerPropertyController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{property}', 'show')->whereNumber('property')->name('show');
            Route::patch('/{property}', 'update')->whereNumber('property')->name('update');
            Route::delete('/{property}', 'destroy')->whereNumber('property')->name('destroy');
            Route::post('/{property}/submit', 'submit')->whereNumber('property')->name('submit');
            Route::post('/{property}/photos', 'uploadPhotos')->whereNumber('property')->middleware('throttle:10,1')->name('photos.store');
            Route::get('/{property}/rooms', [OwnerPropertyRoomController::class, 'index'])->whereNumber('property')->name('rooms.index');
            Route::post('/{property}/rooms', [OwnerPropertyRoomController::class, 'store'])->whereNumber('property')->middleware('throttle:30,1')->name('rooms.store');
            Route::patch('/{property}/rooms/{room}', [OwnerPropertyRoomController::class, 'update'])->whereNumber('property')->whereNumber('room')->middleware('throttle:30,1')->name('rooms.update');
            Route::delete('/{property}/rooms/{room}', [OwnerPropertyRoomController::class, 'destroy'])->whereNumber('property')->whereNumber('room')->middleware('throttle:30,1')->name('rooms.destroy');

            Route::get('/{property}/photos/{photo}', [PropertyPhotoController::class, 'owner'])
                ->whereNumber('property')->whereNumber('photo')->name('photos.show');
            Route::delete('/{property}/photos/{photo}', 'deletePhoto')
                ->whereNumber('property')->whereNumber('photo')->name('photos.destroy');
            Route::patch('/{property}/visibility', 'updateVisibility')->whereNumber('property')->name('visibility.update');
            Route::patch('/{property}/availability', 'updateAvailability')
                ->whereNumber('property')->name('availability.update');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'role:admin', 'admin.activity'])
        ->prefix('admin')->name('admin.')->group(function (): void {
            Route::prefix('contact-settings')->name('contact-settings.')->controller(AdminContactSettingsController::class)->group(function (): void {
                Route::get('/', 'show')->name('show');
                Route::put('/', 'update')->name('update');
            });
            Route::prefix('users')->name('users.')->controller(AdminUserModerationController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/{user}', 'show')->whereNumber('user')->name('show');
                Route::post('/{user}/approve', 'approve')->whereNumber('user')->name('approve');
                Route::post('/{user}/block', 'block')->whereNumber('user')->name('block');
            });

            Route::prefix('properties')->name('properties.')->group(function (): void {
                Route::get('/', [AdminPropertyModerationController::class, 'all'])->name('index');
                Route::get('/pending', [AdminPropertyModerationController::class, 'index'])->name('pending');
                Route::get('/{property}/photos/{photo}', [PropertyPhotoController::class, 'admin'])
                    ->whereNumber('property')->whereNumber('photo')->name('photos.show');
                Route::patch('/{property}/availability', [AdminPropertyModerationController::class, 'updateAvailability'])
                    ->whereNumber('property')->name('availability.update');
                Route::get('/{property}', [AdminPropertyModerationController::class, 'show'])->whereNumber('property')->name('show');
                Route::post('/{property}/approve', [AdminPropertyModerationController::class, 'approve'])->whereNumber('property')->name('approve');
                Route::post('/{property}/cancel', [AdminPropertyModerationController::class, 'cancel'])->whereNumber('property')->name('cancel');
                Route::post('/{property}/reject', [AdminPropertyModerationController::class, 'cancel'])->whereNumber('property')->name('reject');
            });

            Route::prefix('identity-documents')->name('identity-documents.')
                ->controller(AdminIdentityDocumentController::class)->group(function (): void {
                    Route::get('/', 'index')->name('index');
                    Route::get('/{document}/file', 'download')->whereNumber('document')->name('file');
                    Route::post('/{document}/approve', 'approve')->whereNumber('document')->name('approve');
                    Route::post('/{document}/reject', 'reject')->whereNumber('document')->name('reject');
                });

            Route::prefix('support-tickets')->name('support-tickets.')
                ->controller(AdminSupportTicketController::class)->group(function (): void {
                    Route::get('/assignees', 'assignees')->name('assignees');
                    Route::get('/', 'index')->name('index');
                    Route::get('/{ticket}/attachments/{attachment}', 'downloadAttachment')
                        ->whereNumber('ticket')->whereNumber('attachment')->name('attachments.download');
                    Route::get('/{ticket}', 'show')->whereNumber('ticket')->name('show');
                    Route::patch('/{ticket}', 'update')->whereNumber('ticket')->name('update');
                });

            Route::prefix('payments')->name('payments.')
                ->controller(AdminPaymentController::class)->group(function (): void {
                    Route::get('/', 'index')->name('index');
                    Route::get('/{payment}', 'show')->whereNumber('payment')->name('show');
                });

            Route::prefix('broker-commission-offers')->name('broker-commission-offers.')
                ->controller(AdminBrokerCommissionOfferController::class)->group(function (): void {
                    Route::get('/', 'index')->name('index');
                    Route::post('/{offer}/approve', 'approve')->whereNumber('offer')->name('approve');
                    Route::post('/{offer}/reject', 'reject')->whereNumber('offer')->name('reject');
                });

            Route::prefix('student-documents')->name('student-documents.')->controller(AdminStudentVerificationController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/{document}/file', 'download')->whereNumber('document')->name('file');
                Route::post('/{document}/approve', 'approve')->whereNumber('document')->name('approve');
                Route::post('/{document}/reject', 'reject')->whereNumber('document')->name('reject');
            });

            Route::prefix('reviews')->name('reviews.')->controller(AdminReviewController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/{review}', 'show')->whereNumber('review')->name('show');
                Route::post('/{review}/approve', 'approve')->whereNumber('review')->name('approve');
                Route::post('/{review}/reject', 'reject')->whereNumber('review')->name('reject');
            });

            Route::prefix('bookings')->name('bookings.')->controller(AdminBookingController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/{booking}', 'show')->whereNumber('booking')->name('show');
            });

            Route::prefix('viewing-appointments')->name('viewing-appointments.')->controller(AdminViewingController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
            });

            Route::prefix('rentals')->name('rentals.')->controller(AdminRentalController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/{rental}', 'show')->whereNumber('rental')->name('show');
                Route::get('/{rental}/handovers/{handover}/attachments/{attachment}', [RentalHandoverController::class, 'adminDownloadAttachment'])
                    ->whereNumber('rental')->whereNumber('handover')->whereNumber('attachment')->name('handovers.attachments.download');
            });

            Route::prefix('reports')->name('reports.')->controller(PropertyReportController::class)->group(function (): void {
                Route::get('/', 'adminIndex')->name('index');
                Route::post('/', 'adminStore')->name('store');
                Route::get('/{report}', 'show')->whereNumber('report')->name('show');
                Route::patch('/{report}/status', 'updateStatus')->whereNumber('report')->name('status.update');
            });

            Route::prefix('amenities')->name('amenities.')->controller(AmenityController::class)->group(function (): void {
                Route::get('/', 'adminIndex')->name('index');
                Route::post('/', 'store')->name('store');
                Route::patch('/{amenity}', 'update')->whereNumber('amenity')->name('update');
                Route::delete('/{amenity}', 'destroy')->whereNumber('amenity')->name('destroy');
            });

            Route::prefix('commissions')->name('commissions.')->controller(AdminCommissionController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::put('/settings', 'updateSettings')->name('settings.update');
                Route::get('/entries', 'entries')->name('entries');
                Route::post('/preview', 'preview')->name('preview');
                Route::post('/campaigns', 'storeCampaign')->name('campaigns.store');
                Route::patch('/campaigns/{campaign}', 'updateCampaign')->whereNumber('campaign')->name('campaigns.update');
            });

            Route::prefix('integrations')->name('integrations.')->controller(AdminIntegrationsController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::put('/google', 'updateGoogle')->name('google.update');
                Route::post('/google/test', 'testGoogleConnection')->middleware('throttle:5,1')->name('google.test');
                Route::post('/kashier/test', 'testKashierConnection')->middleware('throttle:5,1')->name('kashier.test');
            });

            Route::prefix('firebase')->name('firebase.')->controller(AdminFirebaseController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/settings', 'updateSettings')->name('settings.update');
                Route::post('/test-connection', 'testConnection')->middleware('throttle:5,1')->name('test-connection');
                Route::get('/devices', 'devices')->name('devices.index');
                Route::delete('/devices/{device}', 'destroyDevice')->whereNumber('device')->name('devices.destroy');
                Route::post('/devices/{device}/test', 'testDevice')->whereNumber('device')->middleware('throttle:10,1')->name('devices.test');
                Route::get('/broadcasts', 'broadcasts')->name('broadcasts.index');
                Route::post('/broadcasts', 'sendBroadcast')->middleware('throttle:5,1')->name('broadcasts.store');
            });

            Route::get('/activity', [AdminActivityLogController::class, 'index'])->name('activity.index');

            Route::prefix('content')->name('content.')->controller(AdminContentController::class)->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/upload-image', 'uploadImage')->middleware('throttle:20,1')->name('upload-image');
                Route::post('/', 'store')->name('store');
                Route::patch('/{content}', 'update')->whereNumber('content')->name('update');
                Route::delete('/{content}', 'destroy')->whereNumber('content')->name('destroy');
            });
        });

    Route::prefix('company')->name('company.')->group(function (): void {
        Route::post('/auth/login', [CompanyAuthController::class, 'login'])
            ->middleware('throttle:5,1')->name('auth.login');

        Route::middleware(['auth:sanctum', 'account.approved', 'ability:company-dashboard'])->group(function (): void {
            Route::post('/auth/logout', [CompanyAuthController::class, 'logout'])->name('auth.logout');
            Route::get('/workspaces', [CompanyAuthController::class, 'workspaces'])->name('workspaces.index');

            Route::prefix('workspaces/{company}')
                ->name('workspaces.')
                ->middleware('company.workspace')
                ->group(function (): void {
                    Route::controller(CompanyStaffController::class)->group(function (): void {
                        Route::get('/staff', 'index')->name('staff.index');
                        Route::post('/staff', 'store')->middleware('throttle:10,1')->name('staff.store');
                        Route::patch('/staff/{membership}/permissions', 'updatePermissions')
                            ->whereNumber('membership')->name('staff.permissions.update');
                        Route::patch('/staff/{membership}/status', 'updateStatus')->whereNumber('membership')->name('staff.status.update');
                    });

                    Route::get('/settings', [CompanySettingsController::class, 'show'])->name('settings.show');
                    Route::patch('/settings', [CompanySettingsController::class, 'update'])->name('settings.update');
                    Route::get('/audit', [CompanyAuditController::class, 'index'])->name('audit.index');
                    Route::get('/viewing-slots', [OwnerViewingController::class, 'companySlotsIndex'])->name('viewing-slots.index');
                    Route::post('/properties/{property}/viewing-slots', [OwnerViewingController::class, 'companySlotsStore'])
                        ->whereNumber('property')->name('viewing-slots.store');
                    Route::patch('/viewing-slots/{slot}', [OwnerViewingController::class, 'companySlotsUpdate'])
                        ->whereNumber('slot')->name('viewing-slots.update');
                    Route::delete('/viewing-slots/{slot}', [OwnerViewingController::class, 'companySlotsClose'])
                        ->whereNumber('slot')->name('viewing-slots.close');
                    Route::get('/viewing-appointments', [OwnerViewingController::class, 'companyAppointmentsIndex'])
                        ->name('viewing-appointments.index');
                    Route::post('/viewing-appointments/{appointment}/approve', [OwnerViewingController::class, 'companyApprove'])
                        ->whereNumber('appointment')->name('viewing-appointments.approve');
                    Route::post('/viewing-appointments/{appointment}/reject', [OwnerViewingController::class, 'companyReject'])
                        ->whereNumber('appointment')->name('viewing-appointments.reject');
                    Route::post('/viewing-appointments/{appointment}/cancel', [OwnerViewingController::class, 'companyCancelAppointment'])
                        ->whereNumber('appointment')->name('viewing-appointments.cancel');
                    Route::post('/viewing-appointments/{appointment}/complete', [OwnerViewingController::class, 'companyComplete'])
                        ->whereNumber('appointment')->name('viewing-appointments.complete');
                    Route::post('/viewing-appointments/{appointment}/reschedules/{reschedule}/approve', [OwnerViewingController::class, 'companyApproveReschedule'])
                        ->whereNumber('appointment')->whereNumber('reschedule')->name('viewing-appointments.reschedules.approve');
                    Route::post('/viewing-appointments/{appointment}/reschedules/{reschedule}/reject', [OwnerViewingController::class, 'companyRejectReschedule'])
                        ->whereNumber('appointment')->whereNumber('reschedule')->name('viewing-appointments.reschedules.reject');
                    Route::get('/rentals', [CompanyBookingController::class, 'rentalsIndex'])->name('rentals.index');
                    Route::get('/rentals/{rental}', [CompanyBookingController::class, 'rentalsShow'])->whereNumber('rental')->name('rentals.show');
                    Route::patch('/rentals/{rental}/cancel', [CompanyBookingController::class, 'cancelRental'])
                        ->whereNumber('rental')->name('rentals.cancel');
                    Route::post('/rentals/{rental}/cancellation-requests', [RentalLifecycleController::class, 'companyRequestCancellation'])
                        ->whereNumber('rental')->middleware('throttle:5,1')->name('rentals.cancellation-requests.store');
                    Route::post('/rentals/{rental}/cancellation-requests/{cancellationRequest}/accept', [RentalLifecycleController::class, 'companyAcceptCancellation'])
                        ->whereNumber('rental')->whereNumber('cancellationRequest')->middleware('throttle:10,1')->name('rentals.cancellation-requests.accept');
                    Route::post('/rentals/{rental}/cancellation-requests/{cancellationRequest}/decline', [RentalLifecycleController::class, 'companyDeclineCancellation'])
                        ->whereNumber('rental')->whereNumber('cancellationRequest')->middleware('throttle:10,1')->name('rentals.cancellation-requests.decline');
                    Route::post('/rentals/{rental}/cancellation-requests/{cancellationRequest}/withdraw', [RentalLifecycleController::class, 'companyWithdrawCancellation'])
                        ->whereNumber('rental')->whereNumber('cancellationRequest')->middleware('throttle:10,1')->name('rentals.cancellation-requests.withdraw');
                    Route::post('/rentals/{rental}/renewal-requests', [RentalLifecycleController::class, 'companyRequestRenewal'])
                        ->whereNumber('rental')->middleware('throttle:5,1')->name('rentals.renewal-requests.store');
                    Route::post('/rentals/{rental}/renewal-requests/{renewalRequest}/withdraw', [RentalLifecycleController::class, 'companyWithdrawRenewal'])
                        ->whereNumber('rental')->whereNumber('renewalRequest')->middleware('throttle:10,1')->name('rentals.renewal-requests.withdraw');
                    Route::post('/rentals/{rental}/handovers/{type}', [RentalHandoverController::class, 'companyStore'])
                        ->whereNumber('rental')->where('type', 'check-in|check-out')->middleware('throttle:10,1')->name('rentals.handovers.store');
                    Route::post('/rentals/{rental}/handovers/{handover}/confirm', [RentalHandoverController::class, 'companyConfirm'])
                        ->whereNumber('rental')->whereNumber('handover')->name('rentals.handovers.confirm');
                    Route::post('/rentals/{rental}/handovers/{handover}/dispute', [RentalHandoverController::class, 'companyDispute'])
                        ->whereNumber('rental')->whereNumber('handover')->name('rentals.handovers.dispute');
                    Route::patch('/rentals/{rental}/handovers/{handover}', [RentalHandoverController::class, 'companyRevise'])
                        ->whereNumber('rental')->whereNumber('handover')->name('rentals.handovers.revise');
                    Route::post('/rentals/{rental}/handovers/{handover}/attachments', [RentalHandoverController::class, 'companyUploadAttachments'])
                        ->whereNumber('rental')->whereNumber('handover')->middleware('throttle:10,1')->name('rentals.handovers.attachments.store');
                    Route::get('/rentals/{rental}/handovers/{handover}/attachments/{attachment}', [RentalHandoverController::class, 'companyDownloadAttachment'])
                        ->whereNumber('rental')->whereNumber('handover')->whereNumber('attachment')->name('rentals.handovers.attachments.download');

                    Route::prefix('properties')->name('properties.')
                        ->controller(CompanyPropertyController::class)
                        ->group(function (): void {
                            Route::get('/', 'index')->name('index');
                            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
                            Route::get('/{property}', 'show')->whereNumber('property')->name('show');
                            Route::patch('/{property}', 'update')->whereNumber('property')->name('update');
                            Route::delete('/{property}', 'destroy')->whereNumber('property')->name('destroy');
                            Route::get('/{property}/rooms', [CompanyPropertyRoomController::class, 'index'])->whereNumber('property')->name('rooms.index');
                            Route::post('/{property}/rooms', [CompanyPropertyRoomController::class, 'store'])->whereNumber('property')->middleware('throttle:30,1')->name('rooms.store');
                            Route::patch('/{property}/rooms/{room}', [CompanyPropertyRoomController::class, 'update'])
                                ->whereNumber('property')->whereNumber('room')->middleware('throttle:30,1')->name('rooms.update');
                            Route::delete('/{property}/rooms/{room}', [CompanyPropertyRoomController::class, 'destroy'])
                                ->whereNumber('property')->whereNumber('room')->middleware('throttle:30,1')->name('rooms.destroy');
                            Route::post('/{property}/photos', 'uploadPhotos')->whereNumber('property')->middleware('throttle:10,1')->name('photos.store');
                            Route::get('/{property}/photos/{photo}', [PropertyPhotoController::class, 'company'])
                                ->whereNumber('property')->whereNumber('photo')->name('photos.show');
                            Route::delete('/{property}/photos/{photo}', 'deletePhoto')
                                ->whereNumber('property')->whereNumber('photo')->name('photos.destroy');
                            Route::patch('/{property}/availability', 'updateAvailability')
                                ->whereNumber('property')->name('availability.update');
                            Route::post('/{property}/submit', 'submit')->whereNumber('property')->name('submit');
                        });

                    Route::prefix('bookings')->name('bookings.')
                        ->controller(CompanyBookingController::class)
                        ->group(function (): void {
                            Route::get('/', 'index')->name('index');
                            Route::get('/{booking}', 'show')->whereNumber('booking')->name('show');
                            Route::patch('/{booking}/approve', 'approve')->whereNumber('booking')->name('approve');
                            Route::patch('/{booking}/reject', 'reject')->whereNumber('booking')->name('reject');
                            Route::post('/{booking}/rental', 'proposeRental')->whereNumber('booking')->name('rental.store');
                        });
                });
        });
    });

    Route::middleware(['auth:sanctum', 'account.approved', 'ability:platform-dashboard', 'platform.permission:platform.permissions.manage'])
        ->prefix('admin/platform-staff')->name('admin.platform-staff.')
        ->controller(PlatformStaffController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:5,1')->name('store');
            Route::patch('/{membership}/role', 'updateRole')->whereNumber('membership')->name('role.update');
            Route::patch('/{membership}/status', 'updateStatus')->whereNumber('membership')->name('status.update');
        });

    Route::middleware(['auth:sanctum', 'account.approved', 'ability:platform-dashboard'])
        ->get('/admin/platform-audit', [PlatformAuditController::class, 'index'])
        ->middleware('platform.permission:platform.audit.view')
        ->name('admin.platform-audit.index');

    Route::middleware(['auth:sanctum', 'account.approved', 'ability:platform-dashboard'])
        ->prefix('admin/companies')->name('admin.companies.')
        ->controller(PlatformCompanyController::class)
        ->group(function (): void {
            Route::get('/', 'index')
                ->middleware('platform.permission:platform.companies.view')->name('index');
            Route::post('/', 'store')->middleware([
                'throttle:5,1',
                'platform.permission:platform.companies.create',
            ])->name('store');
            Route::patch('/{company}/status', 'updateStatus')
                ->middleware('platform.permission:platform.companies.suspend')
                ->name('status.update');
        });
});
