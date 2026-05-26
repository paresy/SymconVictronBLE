<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/VictronBLEParser.php';

class VictronBLESolarCharger extends IPSModuleStrict
{
    private const BT_TX_GUID = '{C3D4E5F6-7A8B-9C0D-1E2F-3A4B5C6D7E8F}';
    private const BT_RX_GUID = '{A6E2B2F0-4B7A-4E3C-9C1D-8F5A3D6E7B90}';

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('EncryptionKey', '');
        $this->RegisterPropertyInteger('Poller', 30);

        // Profiles
        if (!IPS_VariableProfileExists('VBSC.OperationMode')) {
            IPS_CreateVariableProfile('VBSC.OperationMode', VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileAssociation('VBSC.OperationMode', 0, $this->Translate('Off'), '', -1);
            IPS_SetVariableProfileAssociation('VBSC.OperationMode', 1, $this->Translate('Low Power'), '', 0x808080);
            IPS_SetVariableProfileAssociation('VBSC.OperationMode', 2, $this->Translate('Fault'), '', 0xFF0000);
            IPS_SetVariableProfileAssociation('VBSC.OperationMode', 3, $this->Translate('Bulk'), '', 0xFF8000);
            IPS_SetVariableProfileAssociation('VBSC.OperationMode', 4, $this->Translate('Absorption'), '', 0xFFFF00);
            IPS_SetVariableProfileAssociation('VBSC.OperationMode', 5, $this->Translate('Float'), '', 0x00FF00);
            IPS_SetVariableProfileAssociation('VBSC.OperationMode', 6, $this->Translate('Storage'), '', 0x0080FF);
            IPS_SetVariableProfileAssociation('VBSC.OperationMode', 7, $this->Translate('Equalize'), '', 0x8000FF);
            IPS_SetVariableProfileAssociation('VBSC.OperationMode', 252, $this->Translate('External Control'), '', 0x808080);
        }

        // Variables
        $this->RegisterVariableInteger('ChargeState', $this->Translate('Charge State'), 'VBSC.OperationMode', 0);
        $this->RegisterVariableString('ChargerError', $this->Translate('Charger Error'), '', 1);
        $this->RegisterVariableFloat('BatteryVoltage', $this->Translate('Battery Voltage'), '~Volt', 2);
        $this->RegisterVariableFloat('BatteryChargingCurrent', $this->Translate('Battery Charging Current'), '~Ampere', 3);
        $this->RegisterVariableFloat('YieldToday', $this->Translate('Yield Today'), '~Electricity', 4);
        $this->RegisterVariableFloat('SolarPower', $this->Translate('Solar Power'), '~Watt.3680', 5);
        $this->RegisterVariableFloat('ExternalDeviceLoad', $this->Translate('External Device Load'), '~Ampere', 6);

        // Timer
        $this->RegisterTimer('Update', 0, 'VEBLE_RequestData($_IPS[\'TARGET\']);');
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->SetTimerInterval('Update', $this->ReadPropertyInteger('Poller') * 1000);
    }

    public function ReceiveData(string $JSONString): string
    {
        $data = json_decode($JSONString, true);
        $buffer = hex2bin($data['Buffer']);

        $this->SendDebug('Received', $buffer, 1);

        $key = $this->ReadPropertyString('EncryptionKey');
        if ($key === '') {
            $this->SendDebug('Error', 'No encryption key configured', 0);
            return '';
        }

        $decrypted = VictronBLEParser::decrypt($buffer, $key);
        if ($decrypted === false) {
            $this->SendDebug('Error', 'Decryption failed', 0);
            return '';
        }

        $this->SendDebug('Decrypted', $decrypted, 1);

        $charger = VictronBLEParser::parseSolarCharger($decrypted);

        if ($charger->chargeState !== null) {
            $this->SetValue('ChargeState', $charger->chargeState);
        }

        if ($charger->chargerError !== null) {
            $this->SetValue('ChargerError', VictronBLEParser::getChargerErrorName($charger->chargerError));
        }

        if ($charger->batteryVoltage !== null) {
            $this->SetValue('BatteryVoltage', $charger->batteryVoltage);
        }

        if ($charger->batteryChargingCurrent !== null) {
            $this->SetValue('BatteryChargingCurrent', $charger->batteryChargingCurrent);
        }

        if ($charger->yieldToday !== null) {
            $this->SetValue('YieldToday', $charger->yieldToday);
        }

        if ($charger->solarPower !== null) {
            $this->SetValue('SolarPower', $charger->solarPower);
        }

        if ($charger->externalDeviceLoad !== null) {
            $this->SetValue('ExternalDeviceLoad', $charger->externalDeviceLoad);
        }

        return '';
    }

    public function RequestData(): void
    {
        if (!$this->HasActiveParent()) {
            return;
        }

        $this->SendDataToParent(json_encode([
            'DataID' => self::BT_TX_GUID,
            'Buffer' => '',
        ]));
    }
}
