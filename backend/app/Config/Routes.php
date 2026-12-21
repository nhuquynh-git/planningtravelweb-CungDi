<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Public Routes
$routes->get('/login', 'Home::index');
$routes->get('/register', 'Home::index');
$routes->get('/forgot-password', 'Home::index');
$routes->get('/set-password', 'Home::index');

// API Routes
$routes->group('api', ['filter' => 'cors'], function ($routes) {

    // Public API
    $routes->get('health', 'Api\Health::index');

    // Danh bạ địa điểm và tìm kiếm OSM công khai.
    $routes->get('locations', 'Api\Location::index');
    $routes->get('locations/(:num)', 'Api\Location::show/$1');
    $routes->get('locations/(:num)/reviews', 'Api\Location::reviews/$1');
    $routes->get('locations/search', 'Api\Location::search');
    $routes->get('mini-games', 'Api\MiniGame::index');
    $routes->get('mini-games/random', 'Api\MiniGame::random');
    $routes->get('mini-games/(:num)', 'Api\MiniGame::show/$1');
    $routes->get('affiliate-links', 'Api\MiniGame::affiliates');
    $routes->get('plans', 'Api\Plan::index');
    $routes->get('cities', 'Api\City::index');
    $routes->get('cities/(:num)', 'Api\City::show/$1');
    $routes->get('plans/(:num)', 'Api\Plan::show/$1');
    $routes->get('plans/(:num)/cost', 'Api\Plan::cost/$1');
    $routes->get('plans/(:num)/comments', 'Api\Plan::comments/$1');
    $routes->post('plans/(:num)/shares', 'Api\Plan::share/$1');
    $routes->get('credits/packages', 'Api\Credit::packages');
    $routes->post('payments/bank/webhook', 'Api\PaymentWebhook::bank');

    // Auth Routes (public)
    $routes->group('auth', function ($routes) {
        $routes->post('register', 'Api\Auth::register', ['filter' => 'auth-throttle']);
        $routes->post('verify-otp', 'Api\Auth::verifyOtp', ['filter' => 'auth-throttle']);
        $routes->post('resend-otp', 'Api\Auth::resendOtp', ['filter' => 'auth-throttle']);
        $routes->post('login', 'Api\Auth::login', ['filter' => 'auth-throttle']);
        $routes->post('logout', 'Api\Auth::logout');

        // Quên mật khẩu (MỚI)
        $routes->post('forgot-password', 'Api\Auth::forgotPassword', ['filter' => 'auth-throttle']);
        $routes->post('verify-reset-otp', 'Api\Auth::verifyResetOtp', ['filter' => 'auth-throttle']);
        $routes->post('reset-password', 'Api\Auth::resetPassword', ['filter' => 'auth-throttle']);

        // OAuth Routes - Google & Facebook
        $routes->get('oauth/google', 'Api\Auth::oauthGoogle');
        $routes->get('oauth/google/callback', 'Api\Auth::oauthGoogleCallback');

        $routes->get('oauth/facebook', 'Api\Auth::oauthFacebook');
        $routes->get('oauth/facebook/callback', 'Api\Auth::oauthFacebookCallback');

        $routes->options('(:any)', 'Api\Auth::options');
    });

    // Protected API Routes (require authentication)
    $routes->group('', ['filter' => 'token'], function ($routes) {
        $routes->post('ai/planner', 'Api\AiPlanner::generate');
        $routes->match(['get', 'put', 'patch', 'delete'], 'ai/planner', 'Api\AiPlanner::methodNotAllowed');
        $routes->get('ai/planner/drafts', 'Api\AiPlanner::drafts');
        $routes->post('ai/planner/drafts', 'Api\AiPlanner::saveDraft');
        $routes->get('ai/planner/drafts/(:num)', 'Api\AiPlanner::showDraft/$1');
        $routes->put('ai/planner/drafts/(:num)', 'Api\AiPlanner::updateDraft/$1');
        $routes->delete('ai/planner/drafts/(:num)', 'Api\AiPlanner::discardDraft/$1');
        $routes->get('ai/plans/(:num)/assistant', 'Api\AiPlanAssistant::show/$1');
        $routes->post('ai/plans/(:num)/assistant', 'Api\AiPlanAssistant::send/$1');
        $routes->post('ai/plans/(:num)/assistant/proposals/(:num)/apply', 'Api\AiPlanAssistant::applyProposal/$1/$2');
        $routes->post('ai/plans/(:num)/assistant/proposals/(:num)/dismiss', 'Api\AiPlanAssistant::dismissProposal/$1/$2');
        $routes->post('ai/plans/(:num)/assistant/proposals/(:num)/undo', 'Api\AiPlanAssistant::undoProposal/$1/$2');

        $routes->get('auth/me', 'Api\Auth::me');
        $routes->put('auth/profile', 'Api\Auth::profile');
        $routes->post('auth/avatar', 'Api\Auth::avatar');
        $routes->post('auth/change-password', 'Api\Auth::changePassword');
        $routes->post('auth/set-password', 'Api\Auth::setPassword'); // MỚI

        $routes->get('locations/mine', 'Api\Location::mySubmissions');
        $routes->get('locations/(:num)/suggestion', 'Api\Location::suggestionContext/$1');
        $routes->get('locations/submissions/(:num)/photo', 'Api\Location::submissionPhoto/$1');
        $routes->post('locations/suggestions', 'Api\Location::submit');
        $routes->get('locations/(:num)/my-review', 'Api\Location::myReview/$1');
        $routes->post('locations/(:num)/review', 'Api\Location::saveReview/$1');
        $routes->post('location-reviews/(:num)/report', 'Api\Location::reportReview/$1');

        $routes->get('admin/locations/submissions', 'Api\AdminLocation::submissions');
        $routes->get('admin/locations/pending-counts', 'Api\AdminLocation::pendingCounts');
        $routes->get('admin/locations', 'Api\AdminConsole::locations');
        $routes->get('admin/locations/duplicates', 'Api\AdminConsole::locationDuplicates');
        $routes->post('admin/locations/bulk', 'Api\AdminConsole::bulkLocations');
        $routes->put('admin/locations/(:num)', 'Api\AdminLocation::updateLocation/$1');
        $routes->post('admin/locations/submissions/(:num)/approve', 'Api\AdminLocation::approve/$1');
        $routes->post('admin/locations/submissions/(:num)/reject', 'Api\AdminLocation::reject/$1');
        $routes->post('admin/locations/submissions/bulk', 'Api\AdminLocation::bulkSubmissions');
        $routes->get('admin/location-reviews', 'Api\AdminLocation::pendingReviews');
        $routes->get('admin/location-reviews/(:num)/photo', 'Api\Location::reviewSubmissionPhoto/$1');
        $routes->post('admin/location-reviews/(:num)/approve', 'Api\AdminLocation::approveReview/$1');
        $routes->post('admin/location-reviews/(:num)/reject', 'Api\AdminLocation::rejectReview/$1');
        $routes->post('admin/location-reviews/bulk', 'Api\AdminLocation::bulkReviews');
        $routes->get('admin/location-review-reports', 'Api\AdminLocation::reviewReports');
        $routes->post('admin/location-review-reports/(:num)/resolve', 'Api\AdminLocation::resolveReviewReport/$1');
        $routes->post('admin/location-review-reports/bulk', 'Api\AdminLocation::bulkReviewReports');
        $routes->post('admin/locations/(:num)/cover', 'Api\AdminLocation::chooseCover/$1');
        $routes->post('admin/locations/(:num)/cover/upload', 'Api\AdminLocation::uploadCover/$1');
        $routes->post('admin/plans/(:num)/hide', 'Api\AdminPlan::hide/$1');
        $routes->post('admin/plans/(:num)/restore', 'Api\AdminPlan::restore/$1');
        $routes->get('admin/dashboard', 'Api\AdminConsole::dashboard');
        $routes->get('admin/plans', 'Api\AdminConsole::plans');
        $routes->post('admin/plans/bulk', 'Api\AdminConsole::bulkPlans');
        $routes->post('admin/plans/(:num)/official', 'Api\AdminConsole::official/$1');
        $routes->get('admin/users', 'Api\AdminConsole::users');
        $routes->get('admin/newbie-missions', 'Api\AdminConsole::newbieMissions');
        $routes->post('admin/newbie-missions/(:num)/review', 'Api\AdminConsole::reviewNewbieMission/$1');
        $routes->post('admin/newbie-missions/award', 'Api\AdminConsole::awardNewbieMissions');
        $routes->post('admin/users/bulk', 'Api\AdminConsole::bulkUsers');
        $routes->post('admin/users/(:num)/suspend', 'Api\AdminConsole::suspendUser/$1');
        $routes->post('admin/users/(:num)/restore', 'Api\AdminConsole::restoreUser/$1');
        $routes->post('admin/users/(:num)/admin-role', 'Api\AdminConsole::userRole/$1');
        $routes->post('admin/users/(:num)/credits', 'Api\AdminCredit::grantUser/$1');
        $routes->get('admin/reports', 'Api\AdminConsole::reports');
        $routes->post('admin/reports/bulk', 'Api\AdminConsole::bulkReports');
        $routes->post('admin/reports/(:num)/resolve', 'Api\AdminConsole::resolveReport/$1');
        $routes->get('admin/minigames/posts', 'Api\AdminConsole::minigamePosts');
        $routes->post('admin/minigames/posts/(:num)/moderate', 'Api\AdminConsole::moderateMinigamePost/$1');
        $routes->get('admin/minigames/catalog', 'Api\AdminConsole::catalog');
        $routes->post('admin/minigames/catalog/bulk', 'Api\AdminConsole::bulkCatalog');
        $routes->post('admin/minigames/catalog', 'Api\AdminConsole::saveCatalog');
        $routes->put('admin/minigames/catalog/(:num)', 'Api\AdminConsole::saveCatalog/$1');
        $routes->post('admin/minigames/catalog/(:num)/photo', 'Api\AdminConsole::uploadCatalogPhoto/$1');
        $routes->post('admin/minigames/catalog/(:num)/publish', 'Api\AdminConsole::publishCatalog/$1');
        $routes->get('admin/minigames/affiliates', 'Api\AdminConsole::affiliates');
        $routes->post('admin/minigames/affiliates', 'Api\AdminConsole::saveAffiliate');
        $routes->put('admin/minigames/affiliates/(:num)', 'Api\AdminConsole::saveAffiliate/$1');
        $routes->post('admin/minigames/affiliates/(:num)/active', 'Api\AdminConsole::activateAffiliate/$1');
        $routes->get('admin/audit', 'Api\AdminConsole::audit');

        // Plan / route / địa điểm (GĐ1)
        $routes->post('plans', 'Api\Plan::create');
        $routes->post('plans/(:num)/upgrade', 'Api\Plan::upgrade/$1');
        $routes->get('credits/balance', 'Api\Credit::balance');
        $routes->get('credits/history', 'Api\Credit::history');
        $routes->get('achievements', 'Api\Achievement::summary');
        $routes->post('achievements/redeem', 'Api\Achievement::redeem');
        $routes->get('newbie-mission', 'Api\NewbieMission::summary');
        $routes->post('newbie-mission/minigames/(:num)/view', 'Api\NewbieMission::recordMinigameView/$1');
        $routes->get('credits/orders', 'Api\Credit::orders');
        $routes->get('credits/orders/active', 'Api\Credit::active');
        $routes->post('credits/purchase', 'Api\Credit::purchase');
        $routes->get('credits/orders/(:num)', 'Api\Credit::order/$1');
        $routes->post('credits/orders/(:num)/cancel', 'Api\Credit::cancel/$1');
        $routes->post('credits/orders/(:num)/claim', 'Api\Credit::claim/$1');
        $routes->post('credits/orders/(:num)/report', 'Api\Credit::report/$1');
        $routes->get('credits/orders/(:num)/messages', 'Api\Credit::messages/$1');
        $routes->post('credits/orders/(:num)/messages', 'Api\Credit::messages/$1');
        $routes->get('plans/mine', 'Api\Plan::mine');
        $routes->post('plans/invite-preview', 'Api\Plan::previewInvite');
        $routes->post('plans/join', 'Api\Plan::requestToJoin');
        $routes->delete('plans/(:num)/join-request', 'Api\Plan::cancelJoinRequest/$1');
        $routes->delete('plans/(:num)/membership', 'Api\Plan::leave/$1');
        $routes->post('plans/(:num)/members/(:num)/approve', 'Api\Plan::approveMember/$1/$2');
        $routes->post('plans/(:num)/members/(:num)/reject', 'Api\Plan::rejectMember/$1/$2');
        $routes->get('plans/(:num)/members', 'Api\Plan::members/$1');
        $routes->delete('plans/(:num)/members/(:num)', 'Api\Plan::removeMember/$1/$2');
        $routes->post('plans/(:num)/likes', 'Api\Plan::like/$1');
        $routes->delete('plans/(:num)/likes', 'Api\Plan::unlike/$1');
        $routes->post('plans/(:num)/saves', 'Api\Plan::save/$1');
        $routes->delete('plans/(:num)/saves', 'Api\Plan::unsave/$1');
        $routes->post('plans/(:num)/copy', 'Api\Plan::copy/$1');
        $routes->post('plans/(:num)/comments', 'Api\Plan::createComment/$1');
        $routes->delete('plan-comments/(:num)', 'Api\Plan::deleteComment/$1');
        $routes->post('plan-comments/(:num)/report', 'Api\Plan::reportComment/$1');
        $routes->put('plans/(:num)', 'Api\Plan::update/$1');
        $routes->delete('plans/(:num)', 'Api\Plan::delete/$1');
        $routes->put('plans/(:num)/visibility', 'Api\Plan::visibility/$1');
        $routes->post('plans/(:num)/photo', 'Api\Plan::photo/$1');

        $routes->post('plans/(:num)/routes', 'Api\Plan::addRoute/$1');
        $routes->put('routes/(:num)', 'Api\Plan::updateRoute/$1');
        $routes->delete('routes/(:num)', 'Api\Plan::deleteRoute/$1');
        $routes->post('plans/(:num)/routes/reorder', 'Api\Plan::reorderRoutes/$1');
        $routes->post('routes/(:num)/recalculate-distance', 'Api\Plan::recalculateDistance/$1');

        $routes->post('routes/(:num)/items', 'Api\Plan::addItem/$1');
        $routes->put('route-items/(:num)', 'Api\Plan::updateItem/$1');
        $routes->post('route-items/(:num)/move', 'Api\Plan::moveItem/$1');
        $routes->delete('route-items/(:num)', 'Api\Plan::deleteItem/$1');
        $routes->post('routes/(:num)/items/reorder', 'Api\Plan::reorder/$1');

        // Chi phí thực tế cho plan Premium (US-14..17)
        $routes->get('plans/(:num)/expenses', 'Api\Expense::index/$1');
        $routes->put('plans/(:num)/expenses/shares/(:num)', 'Api\Expense::updateShare/$1/$2');
        $routes->put('plans/(:num)/expenses/items/(:num)', 'Api\Expense::updateItemActualCost/$1/$2');
        $routes->post('plans/(:num)/expenses/items/(:num)/split-equal', 'Api\Expense::splitItemEvenly/$1/$2');
        $routes->post('plans/(:num)/expenses/custom', 'Api\Expense::createCustom/$1');
        $routes->put('plans/(:num)/expenses/custom/(:num)', 'Api\Expense::updateCustom/$1/$2');
        $routes->delete('plans/(:num)/expenses/custom/(:num)', 'Api\Expense::deleteCustom/$1/$2');
        $routes->post('plans/(:num)/expenses/custom/(:num)/split-equal', 'Api\Expense::splitCustom/$1/$2');

        // Thông báo trong ứng dụng
        $routes->get('notifications', 'Api\Notification::index');
        $routes->get('notifications/unread-count', 'Api\Notification::unreadCount');
        $routes->post('notifications/(:num)/read', 'Api\Notification::read/$1');
        $routes->post('notifications/read-all', 'Api\Notification::readAll');

        // Admin kiểm duyệt plan
        $routes->post('admin/plans/(:num)/hide', 'Api\AdminPlan::hide/$1');
        $routes->post('admin/plans/(:num)/restore', 'Api\AdminPlan::restore/$1');

        // Admin đối soát đơn mua lượt (chuyển khoản ngân hàng)
        $routes->get('admin/credit-orders', 'Api\AdminCredit::index');
        $routes->get('admin/credit-orders/(:num)', 'Api\AdminCredit::show/$1');
        $routes->post('admin/credit-orders/(:num)/confirm', 'Api\AdminCredit::confirm/$1');
        $routes->post('admin/credit-orders/(:num)/refund', 'Api\AdminCredit::refund/$1');
        $routes->post('admin/credit-orders/(:num)/approve-review', 'Api\AdminCredit::approveReview/$1');
        $routes->post('admin/credit-orders/(:num)/reject-review', 'Api\AdminCredit::rejectReview/$1');
        $routes->post('admin/credits/grant-self', 'Api\AdminCredit::grantSelf');
        $routes->get('admin/credit-orders/(:num)/messages', 'Api\AdminCredit::messages/$1');
        $routes->post('admin/credit-orders/(:num)/messages', 'Api\AdminCredit::messages/$1');
    });

    // CORS Preflight
    $routes->options('(:any)', function () {
        return service('response')->setStatusCode(204);
    });

});
