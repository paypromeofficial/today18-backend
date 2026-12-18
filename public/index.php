<?php
declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\QuotationController;
use App\Controllers\VenueController;
use Dotenv\Dotenv;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

$app = AppFactory::create();
$app->addBodyParsingMiddleware();
$app->add(new \App\Middleware\CorsMiddleware());
// Auth Routes
$app->post('/api/auth/otp-verify', [AuthController::class, 'verifyOtp']);
$app->post('/api/auth/login-userid', [AuthController::class, 'loginWithUserId']);

// Venue Rate Card & Media Routes (Live Camera + Gallery + Delete)
$app->post('/api/venue/item', [VenueController::class, 'addOrUpdateItem']);
$app->patch('/api/venue/item/{id}/toggle', [VenueController::class, 'toggleItemStatus']);
$app->post('/api/venue/media', [VenueController::class, 'uploadMedia']);
$app->delete('/api/venue/media/{id}', [VenueController::class, 'deleteMedia']);

// Quotations & Payment Ledger Routes
$app->post('/api/quotations', [QuotationController::class, 'createQuotation']);
$app->post('/api/quotations/payment', [QuotationController::class, 'submitPayment']);

// Admin Power Routes (Price Rules, Hero Ad & Featured Free/Paid Override, City FCM Broadcast)
$app->post('/api/admin/price-rules', [AdminController::class, 'savePriceRule']);
$app->patch('/api/admin/hero-ads/{id}', [AdminController::class, 'setHeroAdOverride']);
$app->patch('/api/admin/venues/{id}/featured', [AdminController::class, 'setVenueFeaturedOverride']);
$app->post('/api/admin/broadcast', [AdminController::class, 'sendCityBroadcast']);

$app->run();