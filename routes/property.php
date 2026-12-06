<?php
if (!defined('app')) {
    die('Direct access not permitted');
}

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\PhpRenderer;
use Smalot\PdfParser\Parser;
use Razorpay\Api\Api;
use Razorpay\Api\Errors\SignatureVerificationError;

require_once __DIR__ . '/../api/classes/ContractEnvelope.php';
require_once __DIR__ . '/../api/classes/EscrowStateMachine.php';
require_once __DIR__ . '/../api/classes/FileUploadGuard.php';
require_once __DIR__ . '/../api/classes/HedonicValuationEngine.php';
require_once __DIR__ . '/../api/classes/NaturalLanguageSearch.php';
require_once __DIR__ . '/../api/classes/SecurityAnomalyMonitor.php';
require_once __DIR__ . '/../api/classes/StructuredLogger.php';

$app->get('/property/list', function (Request $request, Response $response) use ($app, $csrf) {
    return $this->get('renderer')->render($response, 'myListing.php', [
        'route' => $app->getRouteCollector()->getRouteParser(),
        'csrf' => $csrf,
    ]);
})->setName('myPropertyList')->add($authMiddleware);

$app->get('/propertyList', function (Request $request, Response $response) use ($app, $queryCache) {
    $db = Database::getInstance();
    Property::constructStatic($db);
    Functions::constructStatic($db);

    $params = $request->getQueryParams();
    $locationList = Property::fetchAllLocations() ?: [];
    $locationAll = array_map(function ($item) { return (string) $item['location_id']; }, $locationList);

    $amenityList = Property::fetchAllAmenity() ?: [];
    $amenityAll = array_map(function ($item) { return (string) $item['amenity_id']; }, $amenityList);

    $minBudget = isset($params['min']) ? trim((string) $params['min']) : '';
    $maxBudget = isset($params['max']) ? trim((string) $params['max']) : '';
    $search = isset($params['s']) ? trim((string) $params['s']) : '';
    $sort = isset($params['sort']) ? trim((string) $params['sort']) : 'newest';
    $page = isset($params['page']) ? max(1, (int) $params['page']) : 1;
    $perPage = isset($params['per_page']) ? max(1, min(48, (int) $params['per_page'])) : 18;

    $rawAvi = isset($params['avi']) ? trim((string) $params['avi']) : '';
    $aviDate = Functions::date_db_format($rawAvi);
    if (!$aviDate) {
        $aviDate = date('Y-m-d', strtotime('+6 months'));
    }

    $decodedLoc = isset($params['fl']) ? json_decode((string) $params['fl'], true) : null;
    $decodedAmenity = isset($params['fa']) ? json_decode((string) $params['fa'], true) : null;
    $decodedType = isset($params['ft']) ? json_decode((string) $params['ft'], true) : null;

    $locationArr = $locationAll;
    if (is_array($decodedLoc) && !empty($decodedLoc)) {
        $filtered = array_values(array_intersect(array_map('strval', $decodedLoc), $locationAll));
        $locationArr = !empty($filtered) ? $filtered : $locationAll;
    }

    $typeArr = ['0', '1'];
    if (is_array($decodedType) && !empty($decodedType)) {
        $filtered = array_values(array_intersect(array_map('strval', $decodedType), ['0', '1']));
        $typeArr = !empty($filtered) ? $filtered : ['0', '1'];
    }

    $amenityArr = $amenityAll;
    if (is_array($decodedAmenity) && !empty($decodedAmenity)) {
        $filtered = array_values(array_intersect(array_map('strval', $decodedAmenity), $amenityAll));
        $amenityArr = !empty($filtered) ? $filtered : $amenityAll;
    }

    $nsVer = $queryCache->getNamespaceVersion('properties');
    $cacheKey = 'prop_list:v' . $nsVer . ':' . json_encode([$typeArr, $minBudget, $maxBudget, $aviDate, $locationArr, $amenityArr, $search, $sort, $page, $perPage]);

    $properties = $queryCache->remember($cacheKey, 45, function () use ($typeArr, $minBudget, $maxBudget, $aviDate, $locationArr, $amenityArr, $search, $sort, $page, $perPage) {
        return Property::fetchAllProperty($_SESSION['userId'], $typeArr, $minBudget, $maxBudget, $aviDate, $locationArr, $amenityArr, $search, $sort, $page, $perPage);
    });

    $renderer = new PhpRenderer('pages');
    return $renderer->render($response, 'listingList.php', [
        'route' => $app->getRouteCollector()->getRouteParser(),
        'properties' => $properties,
        'page' => $page,
    ]);
})->setName('allPropertyList')->add($authMiddleware);

$app->get('/property/add', function (Request $request, Response $response) use ($app, $csrf) {
    return $this->get('renderer')->render($response, 'addLsting.php', [
        'route' => $app->getRouteCollector()->getRouteParser(),
        'csrf' => $csrf,
    ]);
})->setName('addPropertyForm')->add($authMiddleware);

$app->post('/property/add', function (Request $request, Response $response) use ($app, $csrf, $queryCache) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $db = Database::getInstance();
    Property::constructStatic($db);
    Functions::constructStatic($db);

    $locationList = Property::fetchAllLocations() ?: [];
    $locationAllowed = array_map(function ($item) { return (string) $item['location_id']; }, $locationList);
    $amenityList = Property::fetchAllAmenity() ?: [];
    $amenityAllowed = array_map(function ($item) { return (string) $item['amenity_id']; }, $amenityList);

    if (!$csrf->validate('addlisting-form')) {
        return $this->get('renderer')->render($response, 'addLsting.php', [
            'message' => 'Invalid Token, Refresh page',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $data = (array) ($request->getParsedBody() ?? []);
    $uploadedFiles = $request->getUploadedFiles();

    $location = trim((string) ($data['location'] ?? ''));
    $plotSize = trim((string) ($data['plotSize'] ?? ''));
    $price = trim((string) ($data['price'] ?? ''));
    $propertyType = trim((string) ($data['property_type'] ?? ''));
    $description = trim((string) ($data['description'] ?? ''));
    $address = trim((string) ($data['address'] ?? ''));
    $rawAvailable = trim((string) ($data['propert_available_from'] ?? ''));
    $amenityInput = $data['amenity'] ?? null;

    if ($location === '' || $plotSize === '' || $price === '' || $propertyType === '' ||
        $description === '' || $address === '' || !is_array($amenityInput) || empty($amenityInput) ||
        $rawAvailable === '' || !isset($uploadedFiles['property_ownership']) || !isset($uploadedFiles['propert_images'])) {
        return $this->get('renderer')->render($response, 'addLsting.php', [
            'message' => 'All fields and required uploads must be provided.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    if (!in_array($propertyType, ['0', '1'], true)) {
        return $this->get('renderer')->render($response, 'addLsting.php', [
            'message' => 'Invalid Property Type.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $leaseMonths = 0;
    if ($propertyType === '0') {
        $rawLease = trim((string) ($data['lease_months'] ?? ''));
        if (!Functions::isNumber($rawLease) || (int) $rawLease < 1 || (int) $rawLease > 60) {
            return $this->get('renderer')->render($response, 'addLsting.php', [
                'message' => 'Lease duration must be between 1 and 60 months.',
                'route' => $routeParser,
                'csrf' => $csrf,
            ]);
        }
        $leaseMonths = (int) $rawLease;
    }

    if (!in_array($location, $locationAllowed, true)) {
        return $this->get('renderer')->render($response, 'addLsting.php', [
            'message' => 'Invalid Location.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    if (!Functions::isNumber($plotSize) || (int) $plotSize <= 0) {
        return $this->get('renderer')->render($response, 'addLsting.php', [
            'message' => 'Plot size must be a positive integer.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    if (!Functions::isPriceDecimal($price)) {
        return $this->get('renderer')->render($response, 'addLsting.php', [
            'message' => 'Price must be a valid positive amount.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $cleanAmenities = [];
    foreach ($amenityInput as $item) {
        $s = (string) $item;
        if (!in_array($s, $amenityAllowed, true)) {
            return $this->get('renderer')->render($response, 'addLsting.php', [
                'message' => 'Invalid Amenity selection.',
                'route' => $routeParser,
                'csrf' => $csrf,
            ]);
        }
        $cleanAmenities[] = $s;
    }
    $amenityJson = json_encode(array_values(array_unique($cleanAmenities)));

    $availableFrom = Functions::date_db_format($rawAvailable);
    if (!$availableFrom) {
        return $this->get('renderer')->render($response, 'addLsting.php', [
            'message' => 'Invalid availability date (expected DD-MM-YYYY).',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $ownershipDir = dirname(__DIR__) . '/files/upload/ownership';
    $storedOwnership = FileUploadGuard::validateAndStorePsr7Upload($uploadedFiles['property_ownership'], 'pdf', $ownershipDir);
    if (!$storedOwnership['ok']) {
        return $this->get('renderer')->render($response, 'addLsting.php', [
            'message' => 'Ownership proof error: ' . $storedOwnership['error'],
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $imageDir = dirname(__DIR__) . '/files/img/property';
    $storedImage = FileUploadGuard::validateAndStorePsr7Upload($uploadedFiles['propert_images'], 'image', $imageDir);
    if (!$storedImage['ok']) {
        FileUploadGuard::safeUnlink($ownershipDir, $storedOwnership['filename']);
        return $this->get('renderer')->render($response, 'addLsting.php', [
            'message' => 'Property image error: ' . $storedImage['error'],
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $imagesJson = json_encode([$storedImage['filename']]);
    $propertyUid = Functions::secureHexToken(24);
    $userId = (int) $_SESSION['userId'];

    if (Property::addProperty($propertyUid, $location, $plotSize, $price, $propertyType, $description, $imagesJson, $address, $amenityJson, $availableFrom, $storedOwnership['filename'], $leaseMonths, $userId)) {
        $queryCache->bumpNamespace('properties');
        $message = 'Property created successfully.';
    } else {
        FileUploadGuard::safeUnlink($ownershipDir, $storedOwnership['filename']);
        FileUploadGuard::safeUnlink($imageDir, $storedImage['filename']);
        $message = 'Error while creating property.';
    }

    return $this->get('renderer')->render($response, 'addLsting.php', [
        'message' => $message,
        'route' => $routeParser,
        'csrf' => $csrf,
    ]);
})->setName('addProperty')->add($authMiddleware);

$app->get('/property/{uid}', function (Request $request, Response $response, $args) use ($app, $csrf) {
    $db = Database::getInstance();
    Property::constructStatic($db);
    $propertyDetail = Property::fetchPropertyByUID($args['uid']);

    if (!$propertyDetail) {
        return $response->withHeader('Location', $app->getRouteCollector()->getRouteParser()->urlFor('home'))->withStatus(302);
    }

    return $this->get('renderer')->render($response, 'property_details.php', [
        'propertyDetail' => $propertyDetail,
        'route' => $app->getRouteCollector()->getRouteParser(),
        'csrf' => $csrf,
    ]);
})->setName('viewPropertyDetails')->add($authMiddleware);

$app->post('/property/{uid}/payment', function (Request $request, Response $response, $args) use ($app, $csrf) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (!$csrf->validate('initpayment-form')) {
        $_SESSION['errorMessage'] = 'Invalid or expired security token. Please retry.';
        return $response->withHeader('Location', $routeParser->urlFor('viewPropertyDetails', ['uid' => $args['uid']]))->withStatus(302);
    }

    $db = Database::getInstance();
    Property::constructStatic($db);
    $propertyDetail = Property::fetchPropertyByUID($args['uid']);

    if (!$propertyDetail || (int) $propertyDetail['isSold'] === 1) {
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }
    if ((int) $propertyDetail['created_by'] === (int) $_SESSION['userId']) {
        $response->getBody()->write('Owners cannot purchase their own listing.');
        return $response->withStatus(403);
    }

    $receiptId = 'rcpt_' . Functions::secureHexToken(12);
    $keyId = Config::razorpayKeyId();
    $keySecret = Config::razorpayKeySecret();
    if ($keyId !== '' && $keySecret !== '') {
        $api = new Api($keyId, $keySecret);
        $razorpayOrder = $api->order->create([
            'receipt' => $receiptId,
            'amount' => (int) round(((float) $propertyDetail['price']) * 100),
            'currency' => 'INR',
            'payment_capture' => 1,
        ]);
        $orderId = (string) $razorpayOrder['id'];
    } else {
        // Deterministic sandbox order ID when running local sandbox without live Razorpay credentials
        $orderId = 'order_sandbox_' . Functions::secureHexToken(10);
    }

    $_SESSION['razorpay_order_id'] = $orderId;
    $_SESSION['razorpay_property_uid'] = $propertyDetail['property_uid'];

    Property::addPayment(
        $propertyDetail['property_id'],
        $propertyDetail['created_by'],
        $_SESSION['userId'],
        $propertyDetail['price'],
        $receiptId,
        $orderId,
        'INITIATED'
    );

    $paymentJson = [
        'key' => $keyId,
        'amount' => $propertyDetail['price'],
        'name' => 'Cyb3rC1ph3r',
        'description' => 'Property Escrow Settlement',
        'image' => '',
        'prefill' => [
            'name' => $_SESSION['full_name'],
            'email' => $_SESSION['email'],
            'contact' => '',
        ],
        'order_id' => $orderId,
    ];

    $renderer = new PhpRenderer('pages');
    return $renderer->render($response, 'payment.php', [
        'route' => $routeParser,
        'propertyDetail' => $propertyDetail,
        'payment_json' => $paymentJson,
        'csrf' => $csrf,
    ]);
})->setName('paymentPoperty')->add($paymentModeGateMiddleware)->add($authMiddleware);

$app->post('/property/{uid}/buy', function (Request $request, Response $response, $args) use ($app, $csrf, $queryCache) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $propertyUid = (string) $args['uid'];

    $db = Database::getInstance();
    Property::constructStatic($db);
    $propertyDetail = Property::fetchPropertyByUID($propertyUid);

    if (!$propertyDetail || (int) $propertyDetail['isSold'] === 1) {
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    if (!$csrf->validate('submitpayment-form')) {
        $_SESSION['errorMessage'] = 'Session expired. Please retry checkout.';
        return $response->withHeader('Location', $routeParser->urlFor('viewPropertyDetails', ['uid' => $propertyUid]))->withStatus(302);
    }

    $data = (array) ($request->getParsedBody() ?? []);
    $kycEmail = trim((string) ($data['kyc_email'] ?? ''));
    $kycPassword = (string) ($data['kyc_password'] ?? '');

    $kycResult = API::verifyKycCredentials($kycEmail, $kycPassword);
    if (($kycResult['status'] ?? '') !== 'success') {
        $_SESSION['errorMessage'] = 'e-KYC re-verification failed.';
        return $response->withHeader('Location', $routeParser->urlFor('viewPropertyDetails', ['uid' => $propertyUid]))->withStatus(302);
    }

    $orderId = (string) ($_SESSION['razorpay_order_id'] ?? '');
    $orderRow = Property::fetchPaymentByOrder($orderId);
    if (!$orderRow ||
        (int) $orderRow['property_id'] !== (int) $propertyDetail['property_id'] ||
        (int) $orderRow['sender_id'] !== (int) $_SESSION['userId']) {
        StructuredLogger::security('payment_order_binding_mismatch', [
            'user_id' => (int) $_SESSION['userId'],
            'property_uid' => $propertyUid,
        ]);
        $_SESSION['errorMessage'] = 'Payment order verification mismatch.';
        return $response->withHeader('Location', $routeParser->urlFor('viewPropertyDetails', ['uid' => $propertyUid]))->withStatus(302);
    }

    // Run real-time fraud & anomaly monitor before settlement
    $riskReport = SecurityAnomalyMonitor::evaluateTransaction([
        'buyer_id' => (int) $_SESSION['userId'],
        'seller_id' => (int) $propertyDetail['created_by'],
        'buyer_ip' => Functions::get_client_ip(),
        'is_kyc_verified' => ((int) ($_SESSION['isKYC'] ?? 0) === 1),
        'quoted_price_inr' => (float) $orderRow['amount'],
        'current_price_inr' => (float) $propertyDetail['price'],
    ]);
    if ($riskReport['action'] === SecurityAnomalyMonitor::ACTION_BLOCK) {
        StructuredLogger::security('fraud_monitor_blocked_settlement', [
            'property_uid' => $propertyUid,
            'risk_score' => $riskReport['risk_score'],
            'signals' => $riskReport['signals'],
        ]);
        $_SESSION['errorMessage'] = 'Transaction blocked by automated fraud protection.';
        return $response->withHeader('Location', $routeParser->urlFor('viewPropertyDetails', ['uid' => $propertyUid]))->withStatus(302);
    }

    $paymentId = (string) ($data['razorpay_payment_id'] ?? '');
    $signature = (string) ($data['razorpay_signature'] ?? '');

    try {
        $keyId = Config::razorpayKeyId();
        $keySecret = Config::razorpayKeySecret();
        if ($keyId !== '' && $keySecret !== '') {
            $api = new Api($keyId, $keySecret);
            $api->utility->verifyPaymentSignature([
                'razorpay_order_id' => $orderId,
                'razorpay_payment_id' => $paymentId,
                'razorpay_signature' => $signature,
            ]);
        } else {
            $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, Config::webhookSecret());
            if (!hash_equals($expected, $signature)) {
                throw new SignatureVerificationError('Invalid sandbox HMAC signature.');
            }
        }

        if (Property::settleOrderAtomic($propertyUid, $_SESSION['userId'], $orderId, $paymentId, $signature, $kycEmail)) {
            $queryCache->bumpNamespace('properties');
            unset($_SESSION['razorpay_order_id'], $_SESSION['razorpay_property_uid']);
        } else {
            $_SESSION['errorMessage'] = 'Listing was already settled by another buyer (conflict detected).';
        }
    } catch (SignatureVerificationError $e) {
        Property::updatePayment($orderId, $paymentId, $signature, $kycEmail, 'FAILED');
        StructuredLogger::security('payment_signature_rejected', ['order_id' => $orderId]);
        $_SESSION['errorMessage'] = 'Payment signature verification failed.';
    }

    return $response->withHeader('Location', $routeParser->urlFor('viewPropertyDetails', ['uid' => $propertyUid]))->withStatus(302);
})->setName('buyPoperty')->add($paymentModeGateMiddleware)->add($authMiddleware);

$app->get('/property/{uid}/contract', function (Request $request, Response $response, $args) use ($app) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $db = Database::getInstance();
    Property::constructStatic($db);
    $propertyDetail = Property::fetchPropertyByUID($args['uid']);

    // Enforce existence, completed settlement (`isSold == 1`), and buyer/seller party membership
    if (!$propertyDetail || (int) $propertyDetail['isSold'] !== 1) {
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    $userId = (int) $_SESSION['userId'];
    if ($userId !== (int) $propertyDetail['created_by'] && $userId !== (int) $propertyDetail['buyer_id']) {
        StructuredLogger::security('unauthorized_contract_download', [
            'user_id' => $userId,
            'property_uid' => $args['uid'],
        ]);
        $response->getBody()->write('Forbidden: only contract parties may download this agreement.');
        return $response->withStatus(403);
    }

    $envelope = ContractEnvelope::issueContract([
        'property_uid' => $propertyDetail['property_uid'],
        'property_type' => (string) $propertyDetail['property_type'],
        'lease_months' => (int) $propertyDetail['lease_months'],
        'seller_id' => (int) $propertyDetail['created_by'],
        'seller_name' => (string) $propertyDetail['owner_name'],
        'buyer_id' => (int) $propertyDetail['buyer_id'],
        'buyer_name' => (string) $propertyDetail['buyer_name'],
        'location' => (string) $propertyDetail['location'],
        'address' => (string) $propertyDetail['address'],
        'plot_size_sqm' => (int) $propertyDetail['property_size'],
        'price_inr' => (float) $propertyDetail['price'],
        'issued_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string) ($propertyDetail['buy_date'] ?: 'now'))),
    ], Config::contractSigningKey());

    $pdf = new TCPDF();
    $pdf->AddPage();
    $pdf->SetFont('times', '', 10);

    $isLease = (string) $propertyDetail['property_type'] === '0';
    $type = $isLease ? 'LEASE' : 'PURCHASE';
    $p1 = $isLease ? 'LESSOR' : 'SELLER';
    $p2 = $isLease ? 'LESSEE' : 'BUYER';
    $userType = $userId === (int) $propertyDetail['created_by']
        ? ($isLease ? 'Lessor' : 'Seller')
        : ($isLease ? 'Lessee' : 'Buyer');

    $e = function ($v) { return SecurityBootstrap::escape($v); };
    $html = '<h1 style="text-align:center;">' . $type . ' AGREEMENT</h1>'
        . '<h3><b><u>PARTIES</u></b></h3><br>Executed on <b>"' . $e(Functions::date_disp_format($propertyDetail['buy_date'])) . '"</b>:<br><br>'
        . $p1 . ':<br>Name: <b>"' . $e($propertyDetail['owner_name']) . '"</b><br>'
        . 'Email: <b>"' . $e($propertyDetail['owner_email']) . '"</b><br>'
        . 'Address: <b>"' . $e($propertyDetail['owner_address']) . '"</b><br><br>'
        . $p2 . ':<br>Name: <b>"' . $e($propertyDetail['buyer_name']) . '"</b><br>'
        . 'Email: <b>"' . $e($propertyDetail['buyer_email']) . '"</b><br>'
        . 'Address: <b>"' . $e($propertyDetail['buyer_address']) . '"</b><br><br>'
        . 'PROPERTY DESCRIPTION:<br>'
        . 'Address: <b>"' . $e($propertyDetail['address']) . '"</b><br>'
        . 'Property Size: <b>"' . $e($propertyDetail['property_size']) . '" sq m</b><br>'
        . 'Location: <b>"' . $e($propertyDetail['location']) . '"</b>';
    if ($isLease) {
        $html .= '<br>Duration: <b>"' . $e($propertyDetail['lease_months']) . ' Months"</b>';
    }
    $html .= '<br><br>PRICE: <b>"' . $e($propertyDetail['price']) . '"/- Rs</b><br>'
        . '<br>ENTIRE AGREEMENT: This contract represents the canonical signed agreement between the parties.<br><br>'
        . '<b>' . $e($_SESSION['full_name']) . '</b><br><b>' . $userType . '</b>';

    $pdf->writeHTML(preg_replace('!\s+!', ' ', $html), true, false, true);
    $pdf->SetY(-45);
    $pdf->writeHTML('<hr/>', true, false, true, false, 'L');
    $pdf->writeHTML('Algorithm: HMAC-SHA256+MERKLE-SHA256<br/>Merkle Root: ' . $e($envelope['merkle_root']) . '<br/>Signature: ' . $e($envelope['signature']), true, false, true, false, 'L');

    $pdfContent = $pdf->Output('', 'S');
    $response->getBody()->write($pdfContent);
    return $response
        ->withHeader('Content-Type', 'application/pdf')
        ->withHeader('Content-Disposition', 'attachment; filename="contract_' . preg_replace('/[^A-Za-z0-9_-]/', '', $propertyDetail['property_uid']) . '.pdf"');
})->setName('popertyContract')->add($authMiddleware);

$app->get('/check/property', function (Request $request, Response $response) use ($app, $csrf) {
    return $this->get('renderer')->render($response, 'checkProperty.php', [
        'route' => $app->getRouteCollector()->getRouteParser(),
        'csrf' => $csrf,
    ]);
})->setName('checkPropertyForm')->add($authMiddleware);

$app->post('/check/property', function (Request $request, Response $response) use ($app, $csrf) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (!$csrf->validate('checkcontract-form')) {
        return $this->get('renderer')->render($response, 'checkProperty.php', [
            'route' => $routeParser,
            'message' => 'Invalid Token, Refresh page',
            'csrf' => $csrf,
        ]);
    }

    $uploadedFiles = $request->getUploadedFiles();
    if (!isset($uploadedFiles['property_file'])) {
        return $this->get('renderer')->render($response, 'checkProperty.php', [
            'route' => $routeParser,
            'message' => 'PDF contract document is required.',
            'csrf' => $csrf,
        ]);
    }

    $file = $uploadedFiles['property_file'];
    $stream = $file->getStream();
    $stream->rewind();
    $bytes = (string) $stream->getContents();
    $pdfCheck = FileUploadGuard::validatePdfBuffer($bytes);
    if (!$pdfCheck['ok']) {
        return $this->get('renderer')->render($response, 'checkProperty.php', [
            'route' => $routeParser,
            'message' => $pdfCheck['error'],
            'csrf' => $csrf,
        ]);
    }

    $message = 'Invalid or tampered document.';
    try {
        $parser = new Parser();
        $pdf = $parser->parseContent($bytes);
        $text = $pdf->getText();
        if (preg_match('/Merkle Root:\s*([0-9a-f]{64}).*?Signature:\s*([0-9a-f]{64})/si', $text, $m)) {
            $claimedRoot = strtolower($m[1]);
            $claimedSig = strtolower($m[2]);
            // Basic cryptographic structure verification; full field verification is performed via /contract/verify-envelope
            if (strlen($claimedRoot) === 64 && strlen($claimedSig) === 64) {
                $message = 'Cryptographic HMAC-SHA256+Merkle envelope detected. Submit canonical envelope JSON to verify full field integrity.';
            }
        }
    } catch (Throwable $e) {
        $message = 'Unable to parse uploaded PDF document.';
    }

    return $this->get('renderer')->render($response, 'checkProperty.php', [
        'route' => $routeParser,
        'message' => $message,
        'csrf' => $csrf,
    ]);
})->setName('checkProperty')->add($authMiddleware);

// Converted from GET to CSRF-protected POST with owner-only authorization
$app->post('/property/{uid}/remove', function (Request $request, Response $response, $args) use ($app, $csrf, $queryCache) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $propertyUid = (string) $args['uid'];

    if (!$csrf->validate('removeproperty-form')) {
        $_SESSION['errorMessage'] = 'Invalid security token. Please refresh and retry.';
        return $response->withHeader('Location', $routeParser->urlFor('viewPropertyDetails', ['uid' => $propertyUid]))->withStatus(302);
    }

    $db = Database::getInstance();
    Property::constructStatic($db);
    $propertyDetail = Property::fetchPropertyByUID($propertyUid);

    if (!$propertyDetail || (int) $propertyDetail['isSold'] === 1) {
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    if ((int) $propertyDetail['created_by'] !== (int) $_SESSION['userId']) {
        StructuredLogger::security('idor_property_remove_blocked', [
            'actor_id' => (int) $_SESSION['userId'],
            'owner_id' => (int) $propertyDetail['created_by'],
            'property_uid' => $propertyUid,
        ]);
        $response->getBody()->write('Forbidden: you do not own this property.');
        return $response->withStatus(403);
    }

    Property::removeProperty($propertyUid, $_SESSION['userId']);
    $queryCache->bumpNamespace('properties');
    return $response->withHeader('Location', $routeParser->urlFor('myPropertyList'))->withStatus(302);
})->setName('removePoperty')->add($authMiddleware);

$app->get('/property/{uid}/edit', function (Request $request, Response $response, $args) use ($app, $csrf) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $db = Database::getInstance();
    Property::constructStatic($db);
    $propertyDetail = Property::fetchPropertyByUID($args['uid']);

    if (!$propertyDetail || (int) $propertyDetail['isSold'] === 1) {
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    // Critical IDOR fix: enforce object-level ownership
    if ((int) $propertyDetail['created_by'] !== (int) $_SESSION['userId']) {
        StructuredLogger::security('idor_property_edit_form_blocked', [
            'actor_id' => (int) $_SESSION['userId'],
            'owner_id' => (int) $propertyDetail['created_by'],
            'property_uid' => $args['uid'],
        ]);
        $response->getBody()->write('Forbidden: only the listing owner may edit this property.');
        return $response->withStatus(403);
    }

    return $this->get('renderer')->render($response, 'editLsting.php', [
        'route' => $routeParser,
        'propertyDetail' => $propertyDetail,
        'csrf' => $csrf,
    ]);
})->setName('editPopertyForm')->add($authMiddleware);

$app->post('/property/{uid}/edit', function (Request $request, Response $response, $args) use ($app, $csrf, $queryCache) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $propertyUid = (string) $args['uid'];

    $db = Database::getInstance();
    Property::constructStatic($db);
    Functions::constructStatic($db);

    $propertyDetail = Property::fetchPropertyByUID($propertyUid);
    if (!$propertyDetail || (int) $propertyDetail['isSold'] === 1) {
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    // Critical IDOR fix: enforce object-level ownership before accepting any mutation
    if ((int) $propertyDetail['created_by'] !== (int) $_SESSION['userId']) {
        StructuredLogger::security('idor_property_edit_post_blocked', [
            'actor_id' => (int) $_SESSION['userId'],
            'owner_id' => (int) $propertyDetail['created_by'],
            'property_uid' => $propertyUid,
        ]);
        $response->getBody()->write('Forbidden: only the listing owner may update this property.');
        return $response->withStatus(403);
    }

    if (!$csrf->validate('editlisting-form')) {
        return $this->get('renderer')->render($response, 'editLsting.php', [
            'message' => 'Invalid Token, Refresh page',
            'route' => $routeParser,
            'propertyDetail' => $propertyDetail,
            'csrf' => $csrf,
        ]);
    }

    $locationList = Property::fetchAllLocations() ?: [];
    $locationAllowed = array_map(function ($item) { return (string) $item['location_id']; }, $locationList);
    $amenityList = Property::fetchAllAmenity() ?: [];
    $amenityAllowed = array_map(function ($item) { return (string) $item['amenity_id']; }, $amenityList);

    $data = (array) ($request->getParsedBody() ?? []);
    $location = trim((string) ($data['location'] ?? ''));
    $plotSize = trim((string) ($data['plotSize'] ?? ''));
    $price = trim((string) ($data['price'] ?? ''));
    $propertyType = trim((string) ($data['property_type'] ?? ''));
    $description = trim((string) ($data['description'] ?? ''));
    $address = trim((string) ($data['address'] ?? ''));
    $rawAvailable = trim((string) ($data['propert_available_from'] ?? ''));
    $amenityInput = $data['amenity'] ?? null;

    if ($location === '' || $plotSize === '' || $price === '' || $propertyType === '' ||
        $description === '' || $address === '' || !is_array($amenityInput) || empty($amenityInput) ||
        $rawAvailable === '') {
        return $this->get('renderer')->render($response, 'editLsting.php', [
            'message' => 'All fields are required.',
            'route' => $routeParser,
            'propertyDetail' => $propertyDetail,
            'csrf' => $csrf,
        ]);
    }

    if (!in_array($propertyType, ['0', '1'], true)) {
        return $this->get('renderer')->render($response, 'editLsting.php', [
            'message' => 'Invalid Property Type.',
            'route' => $routeParser,
            'propertyDetail' => $propertyDetail,
            'csrf' => $csrf,
        ]);
    }

    $leaseMonths = 0;
    if ($propertyType === '0') {
        $rawLease = trim((string) ($data['lease_months'] ?? ''));
        if (!Functions::isNumber($rawLease) || (int) $rawLease < 1 || (int) $rawLease > 60) {
            return $this->get('renderer')->render($response, 'editLsting.php', [
                'message' => 'Lease duration must be between 1 and 60 months.',
                'route' => $routeParser,
                'propertyDetail' => $propertyDetail,
                'csrf' => $csrf,
            ]);
        }
        $leaseMonths = (int) $rawLease;
    }

    if (!in_array($location, $locationAllowed, true) || !Functions::isNumber($plotSize) || !Functions::isPriceDecimal($price)) {
        return $this->get('renderer')->render($response, 'editLsting.php', [
            'message' => 'Invalid location, size, or price value.',
            'route' => $routeParser,
            'propertyDetail' => $propertyDetail,
            'csrf' => $csrf,
        ]);
    }

    $cleanAmenities = [];
    foreach ($amenityInput as $item) {
        $s = (string) $item;
        if (!in_array($s, $amenityAllowed, true)) {
            return $this->get('renderer')->render($response, 'editLsting.php', [
                'message' => 'Invalid Amenity selection.',
                'route' => $routeParser,
                'propertyDetail' => $propertyDetail,
                'csrf' => $csrf,
            ]);
        }
        $cleanAmenities[] = $s;
    }

    $availableFrom = Functions::date_db_format($rawAvailable);
    if (!$availableFrom) {
        return $this->get('renderer')->render($response, 'editLsting.php', [
            'message' => 'Invalid available date.',
            'route' => $routeParser,
            'propertyDetail' => $propertyDetail,
            'csrf' => $csrf,
        ]);
    }

    if (Property::updateProperty($propertyUid, $location, $plotSize, $price, $propertyType, $description, $address, json_encode(array_values(array_unique($cleanAmenities))), $availableFrom, $leaseMonths, $_SESSION['userId'])) {
        $queryCache->bumpNamespace('properties');
        $message = 'Property updated successfully.';
    } else {
        $message = 'Error while updating property.';
    }

    $propertyDetail = Property::fetchPropertyByUID($propertyUid);
    return $this->get('renderer')->render($response, 'editLsting.php', [
        'message' => $message,
        'route' => $routeParser,
        'propertyDetail' => $propertyDetail,
        'csrf' => $csrf,
    ]);
})->setName('editPoperty')->add($authMiddleware);

$app->get('/property/search/nl', function (Request $request, Response $response) {
    $params = $request->getQueryParams();
    $query = isset($params['q']) ? (string) $params['q'] : '';
    $compiled = NaturalLanguageSearch::parseAndCompile($query);
    $payload = $compiled === false
        ? ['ok' => false, 'error' => 'Invalid natural-language search filter']
        : ['ok' => true, 'ast' => $compiled['ast'], 'bound_params_count' => count($compiled['params'])];
    $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus($compiled === false ? 400 : 200);
})->setName('nlPropertySearch')->add($authMiddleware);

$app->get('/property/{uid}/valuation', function (Request $request, Response $response, $args) {
    $db = Database::getInstance();
    Property::constructStatic($db);
    $propertyDetail = Property::fetchPropertyByUID($args['uid']);
    if (!$propertyDetail) {
        $response->getBody()->write(json_encode(['ok' => false, 'error' => 'Property not found']));
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus(404);
    }
    $amenities = json_decode((string) ($propertyDetail['amenity'] ?? '[]'), true);
    $valuation = HedonicValuationEngine::evaluate([
        'plot_size_sqm' => (float) $propertyDetail['property_size'],
        'price_inr' => (float) $propertyDetail['price'],
        'location_id' => (int) $propertyDetail['location_id'],
        'property_type' => (string) $propertyDetail['property_type'],
        'amenities' => is_array($amenities) ? $amenities : [],
    ]);
    $response->getBody()->write(json_encode(['ok' => true, 'valuation' => $valuation], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
})->setName('propertyHedonicValuation')->add($authMiddleware);

$app->post('/property/{uid}/contract/verify-envelope', function (Request $request, Response $response) {
    $body = $request->getParsedBody();
    if (!is_array($body) || !isset($body['envelope']) || !is_array($body['envelope'])) {
        $response->getBody()->write(json_encode(['ok' => false, 'error' => 'Missing contract envelope payload']));
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus(400);
    }
    $secret = Config::contractSigningKey();
    $reference = isset($body['reference_payload']) && is_array($body['reference_payload']) ? $body['reference_payload'] : null;
    $verification = ContractEnvelope::verifyContract($body['envelope'], $secret, $reference);
    $response->getBody()->write(json_encode(['ok' => true, 'verification' => $verification], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
})->setName('verifyContractEnvelope')->add($authMiddleware);

$app->post('/property/security/evaluate-risk', function (Request $request, Response $response) {
    $body = (array) ($request->getParsedBody() ?? []);
    $result = SecurityAnomalyMonitor::evaluateTransaction($body);
    $response->getBody()->write(json_encode(['ok' => true, 'risk' => $result], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
})->setName('evaluateTransactionRisk')->add($authMiddleware);
