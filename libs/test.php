<?php

require_once __DIR__ . '/VictronBLEParser.php';

// Test cases from the Python test suite

// Test parse decrypted - Absorption
$decrypted = hex2bin('04006c050e000300130000fe409ac069');
$data = VictronBLEParser::parseSolarCharger($decrypted);

assert($data->chargeState === 4, 'chargeState should be 4 (Absorption)');
assert($data->batteryVoltage === 13.88, "batteryVoltage should be 13.88, got {$data->batteryVoltage}");
assert($data->batteryChargingCurrent === 1.4, "batteryChargingCurrent should be 1.4, got {$data->batteryChargingCurrent}");
assert($data->yieldToday === 30.0, "yieldToday should be 30, got {$data->yieldToday}");
assert($data->solarPower === 19.0, "solarPower should be 19, got {$data->solarPower}");
assert($data->externalDeviceLoad === 0.0, "externalDeviceLoad should be 0.0, got {$data->externalDeviceLoad}");

echo "Test 1 (Absorption) passed\n";

// Test Bulk charge
$decrypted = hex2bin('0300f80402000200030000fe8c9a5572');
$data = VictronBLEParser::parseSolarCharger($decrypted);

assert($data->chargeState === 3, 'chargeState should be 3 (Bulk)');

echo "Test 2 (Bulk) passed\n";

// Test MPPT 100
$decrypted = hex2bin('0300fb09650032000901ffff31bc45ad');
$data = VictronBLEParser::parseSolarCharger($decrypted);

assert($data->batteryChargingCurrent === 10.1, "batteryChargingCurrent should be 10.1, got {$data->batteryChargingCurrent}");
assert($data->batteryVoltage === 25.55, "batteryVoltage should be 25.55, got {$data->batteryVoltage}");
assert($data->chargeState === 3, 'chargeState should be 3 (Bulk)');
assert($data->solarPower === 265.0, "solarPower should be 265, got {$data->solarPower}");
assert($data->yieldToday === 500.0, "yieldToday should be 500, got {$data->yieldToday}");
assert($data->externalDeviceLoad === null, "externalDeviceLoad should be null (0x1FF)");

echo "Test 3 (MPPT 100) passed\n";

echo "\nAll tests passed!\n";
