<?php

declare(strict_types=1);

class BitReader
{
    private string $data;
    private int $index = 0;

    public function __construct(string $data)
    {
        $this->data = $data;
    }

    public function readBit(): int
    {
        $byteIndex = $this->index >> 3;
        $bitOffset = $this->index & 7;
        $bit = (ord($this->data[$byteIndex]) >> $bitOffset) & 1;
        $this->index++;
        return $bit;
    }

    public function readUnsignedInt(int $numBits): int
    {
        $value = 0;
        for ($i = 0; $i < $numBits; $i++) {
            $value |= $this->readBit() << $i;
        }
        return $value;
    }

    public function readSignedInt(int $numBits): int
    {
        $value = $this->readUnsignedInt($numBits);
        if ($value & (1 << ($numBits - 1))) {
            return $value - (1 << $numBits);
        }
        return $value;
    }
}

class SolarChargerData
{
    public ?int $chargeState = null;
    public ?int $chargerError = null;
    public ?float $batteryVoltage = null;
    public ?float $batteryChargingCurrent = null;
    public ?float $yieldToday = null;
    public ?float $solarPower = null;
    public ?float $externalDeviceLoad = null;
}

class VictronBLEParser
{
    private const OPERATION_MODES = [
        0 => 'Off',
        1 => 'Low Power',
        2 => 'Fault',
        3 => 'Bulk',
        4 => 'Absorption',
        5 => 'Float',
        6 => 'Storage',
        7 => 'Equalize (manual)',
        9 => 'Inverting',
        11 => 'Power Supply',
        245 => 'Starting Up',
        246 => 'Repeated Absorption',
        247 => 'Recondition',
        248 => 'Battery Safe',
        249 => 'Active',
        252 => 'External Control',
        255 => 'Not Available',
    ];

    private const CHARGER_ERRORS = [
        0 => 'No error',
        1 => 'Battery temperature too high',
        2 => 'Battery voltage too high',
        3 => 'Remote temperature sensor failure',
        4 => 'Remote temperature sensor failure',
        5 => 'Remote temperature sensor failure',
        6 => 'Remote battery voltage sense failure',
        7 => 'Remote battery voltage sense failure',
        8 => 'Remote battery voltage sense failure',
        11 => 'Battery high ripple voltage',
        14 => 'Battery temperature too low',
        17 => 'Charger temperature too high',
        18 => 'Charger over current',
        20 => 'Bulk time limit exceeded',
        21 => 'Current sensor issue',
        22 => 'Internal temperature sensor failure',
        23 => 'Internal temperature sensor failure',
        24 => 'Fan failure',
        26 => 'Terminals overheated',
        27 => 'Charger short circuit',
        28 => 'Power stage issue',
        29 => 'Over-charge protection',
        33 => 'PV over-voltage',
        34 => 'PV over-current',
        35 => 'PV over-power',
        38 => 'Input shutdown (excessive battery voltage)',
        39 => 'Input shutdown (current flow during off)',
        40 => 'PV Input failed to shutdown',
        67 => 'BMS Connection lost',
        114 => 'CPU temperature too high',
        116 => 'Factory calibration data lost',
        117 => 'Invalid/incompatible firmware',
        119 => 'Settings data lost',
    ];

    /**
     * Decrypt Victron BLE advertisement data.
     *
     * @param string $data Raw advertisement payload (binary)
     * @param string $key  Encryption key (hex string, 32 chars = 16 bytes)
     * @return string|false Decrypted data or false on failure
     */
    public static function decrypt(string $data, string $key): string|false
    {
        // Advertisement structure:
        // Byte 0: Record type
        // Byte 1-2: Model ID (u16 LE)
        // Byte 3: Read status / flags
        // Byte 4-5: Last 2 bytes of encryption key for validation
        // Byte 6-7: Data counter (u16 LE, used as nonce)
        // Byte 8+: Encrypted payload

        if (strlen($data) < 9) {
            return false;
        }

        $keyBytes = hex2bin($key);
        if ($keyBytes === false || strlen($keyBytes) !== 16) {
            return false;
        }

        // Validate key hint (bytes 4-5 should match last 2 bytes of key)
        $keyHint = substr($data, 4, 2);
        $keyLast2 = substr($keyBytes, -2);
        if ($keyHint !== $keyLast2) {
            return false;
        }

        // Counter/nonce from bytes 6-7 (u16 LE)
        $counter = unpack('v', substr($data, 6, 2))[1];

        // Build 16-byte CTR nonce: counter (2 bytes LE) + 14 zero bytes
        $nonce = pack('v', $counter) . str_repeat("\x00", 14);

        // Encrypted payload starts at byte 8
        $encrypted = substr($data, 8);

        // AES-128-CTR decryption
        $decrypted = openssl_decrypt(
            $encrypted,
            'aes-128-ctr',
            $keyBytes,
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
            $nonce
        );

        return $decrypted;
    }

    /**
     * Parse decrypted solar charger data.
     */
    public static function parseSolarCharger(string $decrypted): SolarChargerData
    {
        $reader = new BitReader($decrypted);

        $data = new SolarChargerData();

        // Charge State (8 bits)
        $chargeState = $reader->readUnsignedInt(8);
        $data->chargeState = ($chargeState !== 0xFF) ? $chargeState : null;

        // Charger Error (8 bits)
        $chargerError = $reader->readUnsignedInt(8);
        $data->chargerError = ($chargerError !== 0xFF) ? $chargerError : null;

        // Battery voltage in 0.01V increments (16 bits signed)
        $batteryVoltage = $reader->readSignedInt(16);
        $data->batteryVoltage = ($batteryVoltage !== 0x7FFF) ? $batteryVoltage / 100.0 : null;

        // Battery charging current in 0.1A increments (16 bits signed)
        $batteryChargingCurrent = $reader->readSignedInt(16);
        $data->batteryChargingCurrent = ($batteryChargingCurrent !== 0x7FFF) ? $batteryChargingCurrent / 10.0 : null;

        // Yield today in 10Wh increments (16 bits unsigned)
        $yieldToday = $reader->readUnsignedInt(16);
        $data->yieldToday = ($yieldToday !== 0xFFFF) ? $yieldToday * 10.0 : null;

        // Solar power in 1W increments (16 bits unsigned)
        $solarPower = $reader->readUnsignedInt(16);
        $data->solarPower = ($solarPower !== 0xFFFF) ? (float) $solarPower : null;

        // External device load in 0.1A increments (9 bits unsigned)
        $externalDeviceLoad = $reader->readUnsignedInt(9);
        $data->externalDeviceLoad = ($externalDeviceLoad !== 0x1FF) ? $externalDeviceLoad / 10.0 : null;

        return $data;
    }

    /**
     * Get the human-readable name for an operation mode.
     */
    public static function getOperationModeName(int $mode): string
    {
        return self::OPERATION_MODES[$mode] ?? "Unknown ($mode)";
    }

    /**
     * Get the human-readable name for a charger error.
     */
    public static function getChargerErrorName(int $error): string
    {
        return self::CHARGER_ERRORS[$error] ?? "Unknown error ($error)";
    }
}
