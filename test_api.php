<?php

require_once 'vendor/autoload.php';

use PayNexus\Facades\PayNexus;

// Test basic API connection
echo "Testing PayNexus API connection...\n\n";

// Test 1: Health check
echo "1. Testing health endpoint:\n";
$health = PayNexus::testConnection();
echo json_encode($health, JSON_PRETTY_PRINT) . "\n\n";

// Test 2: Merchant info
echo "2. Testing merchant endpoint:\n";
$merchant = PayNexus::getMerchant();
echo json_encode($merchant, JSON_PRETTY_PRINT) . "\n\n";

// Test 3: Payment accounts
echo "3. Testing payment accounts endpoint:\n";
$accounts = PayNexus::getPaymentAccounts();
echo json_encode($accounts, JSON_PRETTY_PRINT) . "\n\n";
