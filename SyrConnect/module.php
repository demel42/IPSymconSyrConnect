<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/common.php';
require_once __DIR__ . '/../libs/local.php';

class SyrConnect extends IPSModuleStrict
{
    use SyrConnect\StubsCommonLib;
    use SyrConnectLocalLib;

    private $VarProf_Profiles;

    private $SemaphoreID;

    private static $SECRET_FIELDS = ['getWFK', 'setWFK'];

    // wird bei einem Server-/Verbindungsfehler gesetzt, damit die restlichen Einzelabrufe eines Durchlaufs unterbleiben
    private $serverFailed = false;

    private function GetSemaphoreTM()
    {
        $semaphoreTM = 5 * 1000;
        return $semaphoreTM;
    }

    public function __construct(int $InstanceID)
    {
        parent::__construct($InstanceID);

        $this->CommonConstruct(__DIR__);
        $this->SemaphoreID = __CLASS__ . '_' . $InstanceID;

        $this->VarProf_Profiles = 'SyrConnect.Profiles_' . $this->InstanceID;
    }

    public function __destruct()
    {
        $this->CommonDestruct();
    }

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyBoolean('module_disable', false);

        $this->RegisterPresentationProperty();

        $this->RegisterPropertyString('host', '');
        $this->RegisterPropertyInteger('port', 5333);

        $this->RegisterPropertyInteger('device_type', self::$DEVICE_TYPE_NONE);

        $this->RegisterPropertyBoolean('use_all', false);

        $this->RegisterPropertyBoolean('with_limits', false);

        $this->RegisterPropertyInteger('update_interval', 60);

        $this->RegisterAttributeInteger('withdrawalBegin', 0);

        $this->RegisterAttributeString('UpdateInfo', json_encode([]));
        $this->RegisterAttributeString('ModuleStats', json_encode([]));

        $this->RegisterTimer('UpdateStatus', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "UpdateStatus", "");');

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
    }

    public function Destroy(): void
    {
        if (IPS_InstanceExists($this->InstanceID) == false) {
            $idents = [
                $this->VarProf_Profiles,
            ];
            foreach ($idents as $ident) {
                if (IPS_VariableProfileExists($ident)) {
                    IPS_DeleteVariableProfile($ident);
                }
            }
        }
        parent::Destroy();
    }

    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);

        $data = $this->MigrateDecode($JSONData);
        if ($data == false) {
            return '';
        }
        $changed = $this->MigratePresentationProperty($data);
        return $changed ? $this->MigrateEncode($data) : '';
    }

    public function MessageSink(int $timestamp, int $senderID, int $message, array $data): void
    {
        parent::MessageSink($timestamp, $senderID, $message, $data);

        if ($message == IPS_KERNELMESSAGE && $data[0] == KR_READY) {
            $module_disable = $this->ReadPropertyBoolean('module_disable');
            if ($module_disable == false) {
                $this->SetUpdateInterval();
            }
        }
    }

    private function CheckModuleConfiguration(): array
    {
        $r = [];

        $host = $this->ReadPropertyString('host');
        if ($host == '') {
            $this->SendDebug(__FUNCTION__, '"host" is needed', 0);
            $r[] = $this->Translate('Hostname must be specified');
        }

        $device_type = $this->ReadPropertyInteger('device_type');
        if ($device_type == self::$DEVICE_TYPE_NONE) {
            $this->SendDebug(__FUNCTION__, '"device_type" must be set', 0);
            $r[] = $this->Translate('Device type must be specified');
        }

        return $r;
    }

    private function CheckModuleUpdate(array $oldInfo, array $newInfo): array
    {
        $r = [];

        if ($this->version2num($oldInfo) < $this->version2num('1.3.1')) {
            $r[] = $this->Translate('Display error in variableprofile \'SyrConnect.Temperature\'');
        }

        return $r;
    }

    private function CompleteModuleUpdate(array $oldInfo, array $newInfo): string
    {
        if ($this->version2num($oldInfo) < $this->version2num('1.3.1')) {
            // Einheit "ºC" (Ordinalzeichen) => "°C" (Gradzeichen)
            if (IPS_VariableProfileExists('SyrConnect.Temperature')) {
                IPS_SetVariableProfileText('SyrConnect.Temperature', '', ' °C');
            }
        }

        return '';
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        // Variablenprofile nur ohne Darstellungen anlegen; vorhandene bleiben erhalten
        if ($this->UsePresentation() == false) {
            $this->InstallVarProfiles(false);
            $this->InstallInstanceVarProfiles();
        }

        $this->MaintainReferences();

        if ($this->CheckPrerequisites() != false) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainStatus(self::$IS_INVALIDPREREQUISITES);
            return;
        }

        if ($this->CheckUpdate() != false) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainStatus(self::$IS_UPDATEUNCOMPLETED);
            return;
        }

        if ($this->CheckConfiguration() != false) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainStatus(self::$IS_INVALIDCONFIG);
            return;
        }

        $device_type = $this->ReadPropertyInteger('device_type');

        $vpos = 1;

        $u = $this->Use4Ident('VLV');
        $this->CommonMaintainVariable('ValveState', $this->Translate('Shut-off valve status'), VARIABLETYPE_INTEGER, 'SyrConnect.ValveState', $vpos++, $u);

        $u = $this->Use4Ident('AB');
        $e = $this->Enable4Ident('AB');
        $this->CommonMaintainVariable('ValveAction', $this->Translate('Shut-off valve action'), VARIABLETYPE_BOOLEAN, 'SyrConnect.ValveAction', $vpos++, $u, $e);
        if ($u) {
            $this->MaintainAction('ValveAction', $e);
        }

        $u = $this->Use4Ident('PRF');
        $e = $this->Enable4Ident('PRF');
        $this->CommonMaintainVariable('ActiveProfile', $this->Translate('Active profile'), VARIABLETYPE_INTEGER, $this->VarProf_Profiles, $vpos++, $u, $e);
        if ($u) {
            $this->MaintainAction('ActiveProfile', $e);
        }

        $u = $this->Use4Ident('DSV');
        $this->CommonMaintainVariable('MicroleakageTestState', $this->Translate('Micro leakage test'), VARIABLETYPE_INTEGER, 'SyrConnect.MicroleakageTestState', $vpos++, $u);

        $u = $this->Use4Ident('BUZ');
        $e = $this->Enable4Ident('BUZ');
        $this->CommonMaintainVariable('Buzzer', $this->Translate('Audible alarm'), VARIABLETYPE_BOOLEAN, 'SyrConnect.Buzzer', $vpos++, $u, $e);
        if ($u) {
            $this->MaintainAction('Buzzer', $e);
        }

        $u = $this->Use4Ident('BAT');
        $this->CommonMaintainVariable('BatteryVoltage', $this->Translate('Battery voltage'), VARIABLETYPE_FLOAT, 'SyrConnect.Voltage', $vpos++, $u);

        $u = $this->Use4Ident('CEL');
        $this->CommonMaintainVariable('Temperature', $this->Translate('Temperature'), VARIABLETYPE_FLOAT, 'SyrConnect.Temperature', $vpos++, $u);

        $u = $this->Use4Ident('CND');
        $this->CommonMaintainVariable('Conductivity', $this->Translate('Conductivity'), VARIABLETYPE_INTEGER, 'SyrConnect.Conductivity', $vpos++, $u);

        $u = $this->Use4Ident('BAR');
        $this->CommonMaintainVariable('InputPressure', $this->Translate('Input pressure'), VARIABLETYPE_FLOAT, 'SyrConnect.Pressure', $vpos++, $u);

        $u = $this->Use4Ident('FLO');
        $this->CommonMaintainVariable('CurrentFlow', $this->Translate('Current flow'), VARIABLETYPE_INTEGER, 'SyrConnect.Flow', $vpos++, $u);

        $u = $this->Use4Ident('AVO');
        $this->CommonMaintainVariable('CurrentWithdrawal', $this->Translate('Current withdrawal'), VARIABLETYPE_FLOAT, 'SyrConnect.Volume', $vpos++, $u);

        $u = $this->Use4Ident('LTV');
        $this->CommonMaintainVariable('LastWithdrawal', $this->Translate('Last withdrawal'), VARIABLETYPE_FLOAT, 'SyrConnect.Volume', $vpos++, $u);

        $u = $this->Use4Ident('VOL');
        $this->CommonMaintainVariable('CumulativeWithdrawal', $this->Translate('Cumulative withdrawal'), VARIABLETYPE_FLOAT, 'SyrConnect.Volume', $vpos++, $u);

        $u = $this->Use4Ident('ALA');
        switch ($device_type) {
            case self::$DEVICE_TYPE_SAFETECH:
                $prf = 'SyrConnect.Alarm_SAFETECH';
                break;
            default:
                $prf = 'SyrConnect.Alarm';
                break;
        }
        $this->CommonMaintainVariable('CurrentAlarm', $this->Translate('Current alarm'), VARIABLETYPE_INTEGER, $prf, $vpos++, $u);

        $u = $this->Use4Ident('WRN');
        $this->CommonMaintainVariable('CurrentWarning', $this->Translate('Current warning'), VARIABLETYPE_INTEGER, 'SyrConnect.Warning', $vpos++, $u);

        $u = $this->Use4Ident('NOT');
        $this->CommonMaintainVariable('CurrentNotification', $this->Translate('Current notification'), VARIABLETYPE_INTEGER, 'SyrConnect.Notification', $vpos++, $u);

        $u = $this->Use4Ident('PFx');
        $this->CommonMaintainVariable('FlowleakageLimit', $this->Translate('Flow leakage limitation'), VARIABLETYPE_INTEGER, 'SyrConnect.Flowleakage', $vpos++, $u);
        $this->CommonMaintainVariable('FlowleakageUtilization', $this->Translate('Flow leakage utilization'), VARIABLETYPE_INTEGER, 'SyrConnect.Utilization', $vpos++, $u);

        $u = $this->Use4Ident('PVx');
        $this->CommonMaintainVariable('VolumeleakageLimit', $this->Translate('Volume leakage limitation'), VARIABLETYPE_INTEGER, 'SyrConnect.Volumeleakage', $vpos++, $u);
        $this->CommonMaintainVariable('VolumeleakageUtilization', $this->Translate('Volume leakage utilization'), VARIABLETYPE_INTEGER, 'SyrConnect.Utilization', $vpos++, $u);

        $u = $this->Use4Ident('PTx');
        $this->CommonMaintainVariable('TimeleakageLimit', $this->Translate('Time leakage limitation'), VARIABLETYPE_INTEGER, 'SyrConnect.Timeleakage', $vpos++, $u);

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainStatus(IS_INACTIVE);
            return;
        }

        $this->MaintainStatus(IS_ACTIVE);

        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->SetUpdateInterval();
        }
    }

    private function GetFormElements()
    {
        $formElements = $this->GetCommonFormElements('Syr Connect');

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            return $formElements;
        }

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'module_disable',
            'caption' => 'Disable instance',
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'host',
                    'caption' => 'Host'
                ],
                [
                    'type'     => 'Select',
                    'name'     => 'device_type',
                    'caption'  => 'Device type',
                    'options'  => $this->DeviceTypeAsOptions(),
                ],
            ],
            'caption' => 'Basic configuration',
        ];

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'use_all',
            'caption' => 'Use of the (undocumented) bulk call instead of individual calls per variable',
        ];

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'with_limits',
            'caption' => 'Variables for current leakage limitations',
        ];

        $formElements[] = [
            'type'    => 'NumberSpinner',
            'name'    => 'update_interval',
            'suffix'  => 'Seconds',
            'minimum' => 0,
            'caption' => 'Update interval',
        ];

        $formElements[] = $this->GetPresentationFormItem();

        $formElements = array_merge($formElements, $this->GetLoggingDebugFormElements(true));

        return $formElements;
    }

    private function GetFormActions()
    {
        $formActions = [];

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            $formActions[] = $this->GetCompleteUpdateFormAction();

            $formActions[] = $this->GetInformationFormItem();
            $formActions[] = $this->GetReferencesFormAction();

            return $formActions;
        }

        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Test access',
            'onClick' => 'IPS_RequestAction($id, "TestAccess", "");',
        ];

        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Update status',
            'onClick' => 'IPS_RequestAction($id, "UpdateStatus", "");',
        ];

        $formActions[] = [
            'type'      => 'ExpansionPanel',
            'caption'   => 'Expert area',
            'expanded'  => false,
            'items'     => [
                $this->GetInstallVarProfilesFormItem(),
                $this->GetInformationFormItem(),
            ],
        ];

        $formActions[] = [
            'type'      => 'ExpansionPanel',
            'caption'   => 'Test area',
            'expanded'  => false,
            'items'     => [
                [
                    'type'    => 'TestCenter',
                ],
            ]
        ];

        $formActions[] = $this->GetReferencesFormAction();

        return $formActions;
    }

    private function SetUpdateInterval(?int $sec = null): void
    {
        if ($sec == '') {
            $sec = $this->ReadPropertyInteger('update_interval');
        }
        $this->MaintainTimer('UpdateStatus', $sec * 1000);
    }

    private function TestAccess(): void
    {
        $this->serverFailed = false;

        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            $msg = $this->GetStatusText() . PHP_EOL;
            $this->PopupMessage($msg);
            return;
        }

        $device_type = $this->ReadPropertyInteger('device_type');
        $use_all = $this->ReadPropertyBoolean('use_all');

        $msg = $this->DeviceType2String($device_type);

        if ($device_type != self::$DEVICE_TYPE_NONE) {
            $jdata = false;
            if ($use_all) {
                if ($this->RetrieveData('all', $jdata) == false) {
                    $this->PopupMessage($this->GetStatusText() . PHP_EOL);
                    return;
                }
                $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskSecrets($jdata, [], self::$SECRET_FIELDS), 0);
            }

            $msg = $this->Translate('Model') . ': ' . $msg . PHP_EOL;

            $msg .= PHP_EOL;

            if ($this->GetData($jdata, 'VER', $val)) {
                $msg .= $this->Translate('Firmware') . ': ' . $val . PHP_EOL;
            }

            if ($this->GetData($jdata, 'SRN', $val)) {
                $msg .= $this->Translate('Serial number') . ': ' . $val . PHP_EOL;
            }

            $msg .= PHP_EOL;

            $msg .= $this->Translate('WLAN') . PHP_EOL;
            if ($this->GetData($jdata, 'WFC', $val) && $val != '') {
                $msg .= ' - ' . $this->Translate('SSID') . ': ' . $val . PHP_EOL;

                $wlan_state = false;
                if ($this->GetData($jdata, 'WFS', $val)) {
                    $wlan_state = (int) $val;
                    $msg .= ' - ' . $this->Translate('Status') . ': ' . $this->WlanState2String($wlan_state) . PHP_EOL;
                }

                if ($wlan_state === self::$WLAN_STATE_CONNECTED) {
                    if ($this->GetData($jdata, 'WFR', $val)) {
                        $msg .= ' - ' . $this->Translate('Signal strengh') . ': ' . intval($val) . '%' . PHP_EOL;
                    }

                    if ($this->GetData($jdata, 'WIP', $val)) {
                        $msg .= ' - ' . $this->Translate('IP') . ': ' . $val . PHP_EOL;
                    }

                    if ($this->GetData($jdata, 'WGW', $val)) {
                        $msg .= ' - ' . $this->Translate('Gateway') . ': ' . $val . PHP_EOL;
                    }
                }
            } else {
                $msg .= ' - ' . $this->Translate('not configured') . PHP_EOL;
            }
            switch ($device_type) {
                case self::$DEVICE_TYPE_SAFETECH:
                    $ret = $this->GetData($jdata, 'MAC', $val);
                    break;
                default:
                    $ret = $this->GetData($jdata, 'MAC1', $val);
                    break;
            }
            if ($ret) {
                $msg .= ' - ' . $this->Translate('MAC') . ': ' . $val . PHP_EOL;
            }

            $msg .= PHP_EOL;

            // LAN nur, wenn das Gerät eine LAN-Schnittstelle hat (EIP wird geliefert)
            if ($this->GetData($jdata, 'EIP', $val)) {
                $msg .= $this->Translate('LAN') . PHP_EOL;
                $msg .= ' - ' . $this->Translate('IP') . ': ' . $val . PHP_EOL;

                if ($this->GetData($jdata, 'EGW', $val)) {
                    $msg .= ' - ' . $this->Translate('Gateway') . ': ' . $val . PHP_EOL;
                }

                if ($this->GetData($jdata, 'MAC2', $val)) {
                    $msg .= ' - ' . $this->Translate('MAC') . ': ' . $val . PHP_EOL;
                }

                $msg .= PHP_EOL;
            }

            $ret = $this->GetData($jdata, 'SLE', $val);
            if ($ret) {
                $val = (float) $val;
                if ($val > 0) {
                    $msg .= $this->Translate('Self-learning phase active') . PHP_EOL;

                    $msg .= ' - ' . $this->TranslateFormat('Remaining duration: {$dur}', ['{$dur}' => $this->seconds2duration($val)]) . PHP_EOL;

                    if ($this->GetData($jdata, 'SLF', $val)) {
                        $msg .= ' - ' . $this->TranslateFormat('Max. flow rate: {$flow} l/h', ['{$flow}' => $val]) . PHP_EOL;
                    }

                    if ($this->GetData($jdata, 'SLV', $val)) {
                        $msg .= ' - ' . $this->TranslateFormat('Max. volume: {$vol} l', ['{$vol}' => $val]) . PHP_EOL;
                    }

                    if ($this->GetData($jdata, 'SLT', $val)) {
                        $val = (float) $val;
                        $msg .= ' - ' . $this->TranslateFormat('Max. duration: {$dur}', ['{$dur}' => $this->seconds2duration($val)]) . PHP_EOL;
                    }
                } else {
                    $msg .= $this->Translate('Self-learning phase inactive') . PHP_EOL;
                }
            }

            $msg .= PHP_EOL;
            if ($this->GetData($jdata, 'NPS', $val)) {
                $val = (float) $val;
                if ($val > 0) {
                    $msg .= $this->Translate('No withdrawal since') . ' ' . $this->seconds2duration($val) . PHP_EOL;
                } else {
                    $msg .= $this->Translate('Withdrawal active') . PHP_EOL;
                }
            }
        }

        $this->PopupMessage($msg);
    }

    private function GetData($jdata, $func, &$data)
    {
        $use_all = $this->ReadPropertyBoolean('use_all');
        if ($use_all) {
            $b = $this->ExtractData($jdata, $func, $val);
        } elseif ($this->serverFailed) {
            $this->SendDebug(__FUNCTION__, 'previous request failed => skip ' . $func, 0);
            $b = false;
        } else {
            $b = $this->RetrieveData($func, $val);
        }
        if ($b) {
            $data = $val;
        }
        return $b;
    }

    private function ExtractData($jdata, $func, &$data): bool
    {
        if (is_array($jdata) == false) {
            return false;
        }
        $key = 'get' . $func;
        if (isset($jdata[$key]) == false) {
            $this->SendDebug(__FUNCTION__, 'missing value ' . $key, 0);
            return false;
        }

        $data = $jdata[$key];
        return true;
    }

    private function UpdateStatus(): void
    {
        $this->serverFailed = false;

        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $device_type = $this->ReadPropertyInteger('device_type');
        $use_all = $this->ReadPropertyBoolean('use_all');

        $update_interval = '';

        $jdata = false;
        if ($use_all) {
            if ($this->RetrieveData('all', $jdata) == false) {
                $this->SendDebug(__FUNCTION__, 'bulk call failed => skip', 0);
                $this->SetUpdateInterval();
                return;
            }
            $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskSecrets($jdata, [], self::$SECRET_FIELDS), 0);
        }

        if ($this->Use4Ident('VLV')) {
            if ($this->GetData($jdata, 'VLV', $val)) {
                $i = (int) $val;
                $this->SendDebug(__FUNCTION__, '... ValveState (VLV)=' . $i, 0);
                $this->SetValue('ValveState', $i);
                if (in_array($i, [self::$VALVE_STATE_CLOSING, self::$VALVE_STATE_OPENING])) {
                    $update_interval = 5;
                }
            }
        }

        if ($this->Use4Ident('AB')) {
            if ($this->GetData($jdata, 'AB', $val)) {
                $b = (bool) $val == false;
                $this->SendDebug(__FUNCTION__, '... ValveAction (AB)=' . $this->bool2str($b), 0);
                $this->SetValue('ValveAction', $b);
            }
        }

        if ($this->Use4Ident('PRF')) {
            if ($this->GetData($jdata, 'PRF', $val)) {
                $i = (int) $val;
                $this->SendDebug(__FUNCTION__, '... ActiveProfile (PRF)=' . $i, 0);
                $this->SetValue('ActiveProfile', $i);
            }
        }

        if ($this->Use4Ident('DSV')) {
            if ($this->GetData($jdata, 'DSV', $val)) {
                $i = (int) $val;
                $this->SendDebug(__FUNCTION__, '... MicroleakageTestState (DSV)=' . $i, 0);
                $this->SetValue('MicroleakageTestState', $i);
            }
        }

        if ($this->Use4Ident('AVO')) {
            if ($this->GetData($jdata, 'AVO', $val)) {
                $f = round((int) $val / 1000, 2);
                $this->SendDebug(__FUNCTION__, '... CurrentWithdrawal (AVO)=' . $f . ' (' . $val . ')', 0);
                $this->SetValue('CurrentWithdrawal', $f);
            }
        }

        if ($this->Use4Ident('BAR')) {
            if ($this->GetData($jdata, 'BAR', $val)) {
                $f = round((int) $val / 1000, 1);
                $this->SendDebug(__FUNCTION__, '... InputPressure (BAR)=' . $f . ' (' . $val . ')', 0);
                $this->SetValue('InputPressure', $f);
            }
        }

        if ($this->Use4Ident('BUZ')) {
            if ($this->GetData($jdata, 'BUZ', $val)) {
                $b = (bool) $val;
                $this->SendDebug(__FUNCTION__, '... Buzzer (BUZ)=' . $this->bool2str($b), 0);
                $this->SetValue('Buzzer', $b);
            }
        }

        if ($this->Use4Ident('BAT')) {
            if ($this->GetData($jdata, 'BAT', $val)) {
                switch ($device_type) {
                    case self::$DEVICE_TYPE_SAFETECH:
                        $f = (float) $val;
                        break;
                    default:
                        $f = round((int) $val / 100, 2);
                        break;
                }
                $this->SendDebug(__FUNCTION__, '... BatteryVoltage (BAT)=' . $f . ' (' . $val . ')', 0);
                $this->SetValue('BatteryVoltage', $f);
            }
        }

        if ($this->Use4Ident('CEL')) {
            if ($this->GetData($jdata, 'CEL', $val)) {
                $f = round((int) $val / 10, 1);
                $this->SendDebug(__FUNCTION__, '... Temperature (CEL)=' . $f . ' (' . $val . ')', 0);
                $this->SetValue('Temperature', $f);
            }
        }

        if ($this->Use4Ident('CND')) {
            if ($this->GetData($jdata, 'CND', $val)) {
                $i = (int) $val;
                $this->SendDebug(__FUNCTION__, '... Conductivity (CND)=' . $i, 0);
                $this->SetValue('Conductivity', $i);
            }
        }

        if ($this->Use4Ident('FLO')) {
            if ($this->GetData($jdata, 'FLO', $val)) {
                $i = (int) $val;
                $this->SendDebug(__FUNCTION__, '... CurrentFlow (FLO)=' . $i, 0);
                $this->SetValue('CurrentFlow', $i);
            }
        }

        if ($this->Use4Ident('LTV')) {
            if ($this->GetData($jdata, 'LTV', $val)) {
                $f = (float) $val;
                $this->SendDebug(__FUNCTION__, '... LastWithdrawal (LTV)=' . $f, 0);
                $this->SetValue('LastWithdrawal', $f);
            }
        }

        if ($this->Use4Ident('VOL')) {
            if ($this->GetData($jdata, 'VOL', $val)) {
                switch ($device_type) {
                    case self::$DEVICE_TYPE_SAFETECH:
                        // {"getVOL":"Vol[L]89555"}
                        if (is_string($val) && preg_match('/\[L\](\d+)/', $val, $matches)) {
                            $f = (float) $matches[1];
                        } else {
                            $f = (float) $val;
                        }
                        break;
                    default:
                        $f = (float) $val;
                        break;
                }
                $this->SendDebug(__FUNCTION__, '... CumulativeWithdrawal (VOL)=' . $f, 0);
                $this->SetValue('CumulativeWithdrawal', $f);
            }
        }

        if ($this->Use4Ident('ALA')) {
            if ($this->GetData($jdata, 'ALA', $val)) {
                $i = hexdec('0x' . $val);
                $this->SendDebug(__FUNCTION__, '... CurrentAlarm (ALA)=' . $i . ' (' . $val . ')', 0);
                $this->SetValue('CurrentAlarm', $i);
            }
        }

        if ($this->Use4Ident('WRN')) {
            if ($this->GetData($jdata, 'WRN', $val)) {
                $i = hexdec('0x' . $val);
                $this->SendDebug(__FUNCTION__, '... CurrentWarning (WRN)=' . $i . ' (' . $val . ')', 0);
                $this->SetValue('CurrentWarning', $i);
            }
        }

        if ($this->Use4Ident('NOT')) {
            if ($this->GetData($jdata, 'NOT', $val)) {
                $i = hexdec('0x' . $val);
                $this->SendDebug(__FUNCTION__, '... CurrentNotification (NOT)=' . $i . ' (' . $val . ')', 0);
                $this->SetValue('CurrentNotification', $i);
            }
        }

        if ($update_interval > 0) {
            $this->SetUpdateInterval($update_interval);
        } else {
            $this->SetUpdateInterval();
        }
    }

    private function LocalRequestAction($ident, $value)
    {
        $device_type = $this->ReadPropertyInteger('device_type');

        $r = true;
        switch ($ident) {
            case 'TestAccess':
                $this->TestAccess();
                break;
            case 'UpdateStatus':
                $this->UpdateStatus();
                break;
            default:
                $r = false;
                break;
        }
        return $r;
    }

    public function RequestAction(string $ident, mixed $value): void
    {
        if ($this->LocalRequestAction($ident, $value)) {
            return;
        }
        if ($this->CommonRequestAction($ident, $value)) {
            return;
        }

        if ($this->GetStatus() == IS_INACTIVE) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $this->SendDebug(__FUNCTION__, 'ident=' . $ident . ', value=' . $value, 0);

        $r = false;
        switch ($ident) {
            case 'ValveAction': // Absperrung öffnen/schließen
                if ($this->Enable4Ident('AB')) {
                    $r = $this->SwitchValve((bool) $value);
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value . ' => ret=' . $this->bool2str($r), 0);
                }
                break;
            case 'ActiveProfile': // Profil setzen
                if ($this->Enable4Ident('PRF')) {
                    $r = $this->SetActiveProfile((int) $value);
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value . ' => ret=' . $this->bool2str($r), 0);
                    if ($r) {
                        $this->SetUpdateInterval(1);
                    }
                }
                break;
            case 'Buzzer': // Absperrung öffnen/schließen
                if ($this->Enable4Ident('BUZ')) {
                    $r = $this->SwitchBuzzer((bool) $value);
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value . ' => ret=' . $this->bool2str($r), 0);
                    if ($r) {
                        $this->SetUpdateInterval(1);
                    }
                }
                break;
            case 'CurrentAlarm': // aktuellen Alarm quittieren
                if ($this->Enable4Ident('ALA')) {
                    $r = $this->ClearCurrentAlarm();
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value . ' => ret=' . $this->bool2str($r), 0);
                    if ($r) {
                        $this->SetUpdateInterval(1);
                    }
                }
                break;
            case 'CurrentWarning': // aktuellen Warnung quittieren
                if ($this->Enable4Ident('WRN')) {
                    $r = $this->ClearCurrentWarning();
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value . ' => ret=' . $this->bool2str($r), 0);
                    if ($r) {
                        $this->SetUpdateInterval(1);
                    }
                }
                break;
            case 'CurrentNotification': // aktuelle Nachricht quittieren
                if ($this->Enable4Ident('NOT')) {
                    $r = $this->ClearCurrentNotification();
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value . ' => ret=' . $this->bool2str($r), 0);
                    if ($r) {
                        $this->SetUpdateInterval(1);
                    }
                }
                break;
                /*
                case 'RMO':		// Regenerationsmodus	1-4 ( 1 Standard, 2 ECO, 3 Power, 4 Automatik)
                case 'RPD':		// Regenerationsintervall	1-3	Tag
                case 'RTM':		// Regerationsuhrzeit	0:00-23:59
                case 'WFC':		// WLAN SSID	true
                case 'WFD':		// WLAN SSID und Key Löschen
                case 'WFK':		// WLAN Key
                 */
                break;
            default:
                $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident, 0);
                break;
        }
        if ($r) {
            $this->SetValue($ident, $value);
        }
    }

    public function SwitchValve(bool $val)
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        if ($this->Enable4Ident('AB') == false) {
            return false;
        }

        $r = $this->TransmitData('AB', $this->bool2str($val));
        return $r;
    }

    public function SetActiveProfile(int $val)
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        if ($this->Enable4Ident('PRF') == false) {
            return false;
        }

        $r = $this->TransmitData('PRF', $val);
        return $r;
    }

    public function SwitchBuzzer(bool $val)
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        if ($this->Enable4Ident('BUZ') == false) {
            return false;
        }

        $r = $this->TransmitData('BUZ', $this->bool2str($val));
        return $r;
    }

    public function ClearCurrentAlarm()
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        if ($this->Enable4Ident('ALM') == false) {
            return false;
        }

        $r = $this->TransmitData('ALM', 255);
        return $r;
    }

    public function ClearCurrentWarning()
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        if ($this->Enable4Ident('WRN') == false) {
            return false;
        }

        $r = $this->TransmitData('WRN', 255);
        return $r;
    }

    public function ClearCurrentNotification()
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        if ($this->Enable4Ident('NOT') == false) {
            return false;
        }

        $r = $this->TransmitData('NOT', 255);
        return $r;
    }

    /*
        case 'RMO':		// Regenerationsmodus	1-4 ( 1 Standard, 2 ECO, 3 Power, 4 Automatik)
        case 'RPD':		// Regenerationsintervall	1-3	Tag
        case 'RTM':		// Regerationsuhrzeit	0:00-23:59
        case 'WFC':		// WLAN SSID	true
        case 'WFD':		// WLAN SSID und Key Löschen
        case 'WFK':		// WLAN Key
     */

    private function RetrieveData($func, &$data): bool
    {
        $host = $this->ReadPropertyString('host');
        $port = $this->ReadPropertyInteger('port');
        $device_type = $this->ReadPropertyInteger('device_type');

        switch ($device_type) {
            case self::$DEVICE_TYPE_SAFETECH:
                $device_key = 'safe-tec';
                break;
            case self::$DEVICE_TYPE_TRIODFR_LS:
            case self::$DEVICE_TYPE_SAFETECH_PLUS:
                $device_key = 'trio';
                break;
            case self::$DEVICE_TYPE_NEOSOFT_2500:
            case self::$DEVICE_TYPE_NEOSOFT_5000:
                $device_key = 'neosoft';
                break;
            default:
                $this->SendDebug(__FUNCTION__, 'unknown device_type=' . $device_type . ' => skip', 0);
                return false;
        }

        $url = 'http://' . $host . ':' . $port . '/' . $device_key . '/get/' . strtolower($func);

        $body = $this->do_HttpRequest($url, $httpcode);
        if ($body == false) {
            // undokumentierter Sammelabruf: ein unbekanntes Kommando beantwortet das Gerät mit "404 Not Found",
            // z. B. wenn der Aufruf aus der Firmware entfernt wurde
            if ($func == 'all' && $httpcode == 404) {
                $this->SetNoBulkCall('got http-code 404');
            }
            return false;
        }

        $jbody = @json_decode($body, true);
        if ($jbody == false) {
            $this->SendDebug(__FUNCTION__, 'json_last_error_msg=' . json_last_error_msg() . ', jbody=' . print_r($jbody, true), 0);
            return false;
        }

        if ($func == 'all') {
            // zur Sicherheit: die Antwort muss die einzelnen "get…"-Werte enthalten ("NSC" = Fehlerkennung laut API)
            $n_vals = 0;
            foreach ($jbody as $key => $val) {
                if (preg_match('/^get[A-Z0-9]+$/', (string) $key) === 1 && $val !== 'NSC') {
                    $n_vals++;
                }
            }
            if ($n_vals < 2) {
                $this->SetNoBulkCall('got ' . $n_vals . ' values, jbody=' . $this->MaskSecrets($jbody, [], self::$SECRET_FIELDS));
                return false;
            }
            $data = $jbody;
        } else {
            $key = 'get' . $func;
            if (isset($jbody[$key]) == false) {
                $this->SendDebug(__FUNCTION__, 'missing value, jbody=' . print_r($jbody, true), 0);
                return false;
            }
            $data = $jbody[$key];
        }
        return true;
    }

    private function SetNoBulkCall($reason): void
    {
        $this->SendDebug(__FUNCTION__, 'bulk call "all" not supported (' . $reason . ')', 0);
        // nur einmal melden: danach ist der Status ungültig und es wird bis zur Änderung der Konfiguration nicht mehr abgerufen
        $this->LogMessage('bulk call "all" is not supported by the device (firmware?), please disable the option', KL_WARNING);
        $this->MaintainStatus(self::$IS_NOBULKCALL);
    }

    private function TransmitData($func, $val)
    {
        $host = $this->ReadPropertyString('host');
        $port = $this->ReadPropertyInteger('port');
        $device_type = $this->ReadPropertyInteger('device_type');

        switch ($device_type) {
            case self::$DEVICE_TYPE_SAFETECH:
                $device_key = 'safe-tec';
                break;
            case self::$DEVICE_TYPE_TRIODFR_LS:
            case self::$DEVICE_TYPE_SAFETECH_PLUS:
                $device_key = 'trio';
                break;
            case self::$DEVICE_TYPE_NEOSOFT_2500:
            case self::$DEVICE_TYPE_NEOSOFT_5000:
                $device_key = 'neosoft';
                break;
            default:
                $this->SendDebug(__FUNCTION__, 'unknown device_type=' . $device_type . ' => skip', 0);
                return false;
        }

        $url = 'http://' . $host . ':' . $port . '/' . $device_key . '/set/' . strtolower($func) . '/' . $val;
        $body = $this->do_HttpRequest($url);
        if ($body == false) {
            return false;
        }

        $jbody = @json_decode($body, true);
        if ($jbody == false) {
            $this->SendDebug(__FUNCTION__, 'json_last_error_msg=' . json_last_error_msg() . ', jbody=' . print_r($jbody, true), 0);
            return false;
        }

        $key = 'set' . $func . $val;
        if (isset($jbody[$key]) == false) {
            $this->SendDebug(__FUNCTION__, 'missing value, jbody=' . print_r($jbody, true), 0);
            return false;
        }

        $ret = $jbody[$key];

        $this->SendDebug(__FUNCTION__, 'func=' . $func . ', val=' . $val . ' => ' . $ret, 0);

        return $ret == 'OK';
    }

    private function do_HttpRequest($url, &$httpcode = null): false|string
    {
        $this->SendDebug(__FUNCTION__, 'http-get: url=' . $url, 0);

        if (IPS_SemaphoreEnter($this->SemaphoreID, $this->GetSemaphoreTM()) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to lock sempahore ' . $this->SemaphoreID, 0);
            return false;
        }

        $time_start = microtime(true);

        $curl_opts = [
            CURLOPT_URL            => $url,
            CURLOPT_HEADER         => true,
            CURLINFO_HEADER_OUT    => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_RETURNTRANSFER => true,
        ];

        // nur bei "Verbindung nicht möglich" (Geräte-Service nicht erreichbar) bis zu 2 mal wiederholen, nicht bei Timeout
        $max_retries = 2;
        $retries = 0;
        do {
            $ch = curl_init();
            curl_setopt_array($ch, $curl_opts);
            $response = curl_exec($ch);
            $cerrno = curl_errno($ch);
            $cerror = $cerrno ? curl_error($ch) : '';
            $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl_info = curl_getinfo($ch);
            if (IPS_GetKernelVersion() < 8.5) {
                curl_close($ch);
            }
            $retry = $cerrno == 7 /* CURLE_COULDNT_CONNECT */ && $retries < $max_retries;
            if ($retry) {
                $retries++;
                $this->SendDebug(__FUNCTION__, ' => got curl-errno ' . $cerrno . ' (' . $cerror . '), retry ' . $retries . '/' . $max_retries, 0);
                IPS_Sleep(500);
            }
        } while ($retry);

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, ' => errno=' . $cerrno . ', httpcode=' . $httpcode . ', duration=' . $duration . 's', 0);
        $this->SendDebug(__FUNCTION__, ' => response=' . $this->MaskSecrets($response, [], self::$SECRET_FIELDS), 0);

        $statuscode = 0;
        $err = '';

        if ($cerrno) {
            $statuscode = self::$IS_SERVERERROR;
            $err = 'got curl-errno ' . $cerrno . ' (' . $cerror . ')';
        } else {
            $header_size = $curl_info['header_size'];
            $head = substr($response, 0, $header_size);
            $body = substr($response, $header_size);
            // $this->SendDebug(__FUNCTION__, ' => head=' . $head, 0);
            // $this->SendDebug(__FUNCTION__, ' => body=' . $body, 0);

            if ($httpcode != 200) {
                if ($httpcode >= 500 && $httpcode <= 599) {
                    $statuscode = self::$IS_SERVERERROR;
                    $err = 'got http-code ' . $httpcode . ' (server error)';
                } else {
                    $statuscode = self::$IS_HTTPERROR;
                    $err = 'got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')';
                }
            }
        }

        IPS_SemaphoreLeave($this->SemaphoreID);

        if ($statuscode) {
            if ($statuscode == self::$IS_SERVERERROR) {
                $this->serverFailed = true;
            }
            $this->SendDebug(__FUNCTION__, '    statuscode=' . $statuscode . ', err=' . $err, 0);
            $this->MaintainStatus($statuscode);
            return false;
        }

        $this->MaintainStatus(IS_ACTIVE);
        return $body;
    }

    private function build_url($url, $params)
    {
        $n = 0;
        if (is_array($params)) {
            foreach ($params as $param => $value) {
                $url .= ($n++ ? '&' : '?') . $param . '=' . rawurlencode(strval($value));
            }
        }
        return $url;
    }

    private function build_header($headerfields)
    {
        $header = [];
        foreach ($headerfields as $key => $value) {
            $header[] = $key . ': ' . $value;
        }
        return $header;
    }

    private function Use4Ident($func)
    {
        $device_type = $this->ReadPropertyInteger('device_type');
        $with_limits = $this->ReadPropertyBoolean('with_limits');

        $r = false;

        if ($device_type == self::$DEVICE_TYPE_TRIODFR_LS) {
            switch ($func) {
                case 'AB':		// Absperrung öffnen/schließen	true/false
                case 'VLV':		// Status der Absperrung
                case 'PRF':		// Aktuell ausgewähltes Profil
                case 'DSV':		// Status der Mikroleckage
                case 'AVO':		// Volumen aktuelle Entnahme in ml
                case 'BAR':		// Eingangsdruck in mbar	0-16000
                case 'BUZ':		// Buzzer On/Off bei Alarm	true/false
                case 'BAT':		// Batteriespannung in 1/100 V	0-1000
                case 'BAR':		// Eingangsdruck in mbar	0-16000
                case 'CEL':		// Temperatur in °C	0-1000
                case 'CND':		// Leitwert in µS/cm	0-5000
                case 'FLO':		// Aktueller Durchfluss in l/h	0-5000
                case 'LTV':		// Letztes gezapftes Volumen in Litern
                case 'SRN':		// Seriennummer des Gerätes
                case 'VER':		// Firmware Version des Gerätes
                case 'VOL':		// Kumulatives Volumen in Litern
                case 'NPS':		// Keine Turbinenimpulse seit.. in s
                case 'ALM':		// Abrufen der letzten 8 Alarme
                case 'WRN':		// Abrufen und Quittierung der aktuellen Warnung
                case 'ALW':		// Abrufen der letzten 8 Warnungen
                case 'NOT':		// Abrufen und Quittieren der aktuellen Benachrichtigung
                case 'ALN':		// Abrufen der letzten 8 Benachrichtigungen
                    $r = true;
                    break;
                case 'PFx':		// maximaler Durchfluss in l/h (0=deaktiviert)
                case 'PVx':		// maximales Volumen einer Entnahme in l (0=deaktiviert)
                case 'PTx':		// maximale Dauer einer Entnahme in Minuten (0=deaktiviert)
                    $r = $this->Enable4Ident('PRF') && $with_limits;
                    break;
                default:
                    break;
            }
        }

        if ($device_type == self::$DEVICE_TYPE_SAFETECH) {
            switch ($func) {
                case 'AB':		// Absperrung öffnen/schließen	true/false
                case 'VLV':		// Status der Absperrung
                case 'PRF':		// Aktuell ausgewähltes Profil
                case 'DSV':		// Status der Mikroleckage
                case 'AVO':		// Volumen aktuelle Entnahme in ml
                case 'BAR':		// Eingangsdruck in mbar	0-16000
                case 'BUZ':		// Buzzer On/Off bei Alarm	true/false
                case 'BAT':		// Batteriespannung in 1/100 V	0-1000
                case 'BAR':		// Eingangsdruck in mbar	0-16000
                case 'CEL':		// Temperatur in °C	0-1000
                case 'CND':		// Leitwert in µS/cm	0-5000
                case 'FLO':		// Aktueller Durchfluss in l/h	0-5000
                case 'LTV':		// Letztes gezapftes Volumen in Litern
                case 'NPS':		// Keine Turbinenimpulse seit.. in s
                case 'SRN':		// Seriennummer des Gerätes
                case 'VER':		// Firmware Version des Gerätes
                case 'VOL':		// Kumulatives Volumen in Litern
                    $r = true;
                    break;
                case 'PFx':		// maximaler Durchfluss in l/h (0=deaktiviert)
                case 'PVx':		// maximales Volumen einer Entnahme in l (0=deaktiviert)
                case 'PTx':		// maximale Dauer einer Entnahme in Minuten (0=deaktiviert)
                    $r = $this->Enable4Ident('PRF') && $with_limits;
                    break;
                default:
                    break;
            }
        }

        if ($device_type == self::$DEVICE_TYPE_SAFETECH_PLUS) {
            switch ($func) {
                case 'AB':		// Absperrung öffnen/schließen	true/false
                case 'VLV':		// Status der Absperrung
                case 'PRF':		// Aktuell ausgewähltes Profil
                case 'DSV':		// Status der Mikroleckage
                case 'AVO':		// Volumen aktuelle Entnahme in ml
                case 'BAR':		// Eingangsdruck in mbar	0-16000
                case 'BUZ':		// Buzzer On/Off bei Alarm	true/false
                case 'BAT':		// Batteriespannung in 1/100 V	0-1000
                case 'BAR':		// Eingangsdruck in mbar	0-16000
                case 'CEL':		// Temperatur in °C	0-1000
                case 'CND':		// Leitwert in µS/cm	0-5000
                case 'FLO':		// Aktueller Durchfluss in l/h	0-5000
                case 'LTV':		// Letztes gezapftes Volumen in Litern
                case 'NPS':		// Keine Turbinenimpulse seit.. in s
                case 'SRN':		// Seriennummer des Gerätes
                case 'VER':		// Firmware Version des Gerätes
                case 'VOL':		// Kumulatives Volumen in Litern
                case 'ALM':		// Abrufen der letzten 8 Alarme
                case 'WRN':		// Abrufen und Quittierung der aktuellen Warnung
                case 'ALW':		// Abrufen der letzten 8 Warnungen
                case 'NOT':		// Abrufen und Quittieren der aktuellen Benachrichtigung
                case 'ALN':		// Abrufen der letzten 8 Benachrichtigungen
                    $r = true;
                    break;
                default:
                    break;
            }
        }

        if ($device_type == self::$DEVICE_TYPE_NEOSOFT_2500) {
            switch ($func) {
                case 'AVO':		// Volumen aktuelle Entnahme in ml
                case 'BUZ':		// Buzzer On/Off bei Alarm	true/false
                case 'FLO':		// Aktueller Durchfluss in l/h	0-5000
                case 'LTV':		// Letztes gezapftes Volumen in Litern
                case 'SRN':		// Seriennummer des Gerätes
                case 'VER':		// Firmware Version des Gerätes
                case 'VOL':		// Kumulatives Volumen in Litern
                case 'VPS1':	// Keine Turbinenimpulse Steuerkopf 1 seit.. in s
                case 'IWH':		// Eingangshärte	1-85	°dH
                case 'OWH':		// Ausgangshärte	1-85	°dH
                case 'SS1':		// Salzvorrat	0-40	Wochen
                case 'SV1':		// Salzmenge	0-40	Kilogramm
                case 'RE1':		// Reserve Kapazität Flasche 1	0-9999	Liter
                case 'RE2':		// Reserve Kapazität Flasche 2	0-9999	Liter
                case 'RG1':		// Regeneration Status 0-2 (0 - keine Regeneration, 1 - Flasche 1 regeneriert, 2 - Flasche 2 regeneriert)
                case 'RTI':		// Zeit bis Regeneration zu Ende	0-5940	Sekunden
                case 'SRH':		// Nächste Halbjährliche Wartung		dd.mm.yyyy
                case 'SRV':		// Nächste Jährliche Wartung		dd.mm.yyyy
                case 'RMO':		// Regenerationsmodus	1-4 ( 1 Standard, 2 ECO, 3 Power, 4 Automatik)
                case 'RPD':		// Regenerationsintervall	1-3	Tag
                case 'RTM':		// Regerationsuhrzeit	0:00-23:59
                case 'ALM':		// Abrufen der letzten 8 Alarme
                case 'WRN':		// Abrufen und Quittierung der aktuellen Warnung
                case 'ALW':		// Abrufen der letzten 8 Warnungen
                case 'NOT':		// Abrufen und Quittieren der aktuellen Benachrichtigung
                case 'ALN':		// Abrufen der letzten 8 Benachrichtigungen
                    $r = true;
                    break;
                default:
                    break;
            }
        }

        if ($device_type == self::$DEVICE_TYPE_NEOSOFT_5000) {
            switch ($func) {
                case 'AVO':		// Volumen aktuelle Entnahme in ml
                case 'BUZ':		// Buzzer On/Off bei Alarm	true/false
                case 'FLO':		// Aktueller Durchfluss in l/h	0-5000
                case 'LTV':		// Letztes gezapftes Volumen in Litern
                case 'SRN':		// Seriennummer des Gerätes
                case 'VER':		// Firmware Version des Gerätes
                case 'VOL':		// Kumulatives Volumen in Litern
                case 'VPS1':	// Keine Turbinenimpulse Steuerkopf 1 seit.. in s
                case 'VPS2':	// Keine Turbinenimpulse Steuerkopf 2 seit.. in s
                case 'IWH':		// Eingangshärte	1-85	°dH
                case 'OWH':		// Ausgangshärte	1-85	°dH
                case 'SS1':		// Salzvorrat	0-40	Wochen
                case 'SV1':		// Salzmenge	0-40	Kilogramm
                case 'RE1':		// Reserve Kapazität Flasche 1	0-9999	Liter
                case 'RE2':		// Reserve Kapazität Flasche 2	0-9999	Liter
                case 'RG1':		// Regeneration Status 0-2 (0 - keine Regeneration, 1 - Flasche 1 regeneriert, 2 - Flasche 2 regeneriert)
                case 'RTI':		// Zeit bis Regeneration zu Ende	0-5940	Sekunden
                case 'SRH':		// Nächste Halbjährliche Wartung		dd.mm.yyyy
                case 'SRV':		// Nächste Jährliche Wartung		dd.mm.yyyy
                case 'RMO':		// Regenerationsmodus	1-4 ( 1 Standard, 2 ECO, 3 Power, 4 Automatik)
                case 'RPD':		// Regenerationsintervall	1-3	Tag
                case 'RTM':		// Regerationsuhrzeit	0:00-23:59
                case 'ALM':		// Abrufen der letzten 8 Alarme
                case 'WRN':		// Abrufen und Quittierung der aktuellen Warnung
                case 'ALW':		// Abrufen der letzten 8 Warnungen
                case 'NOT':		// Abrufen und Quittieren der aktuellen Benachrichtigung
                case 'ALN':		// Abrufen der letzten 8 Benachrichtigungen
                    $r = true;
                    break;
                default:
                    break;
            }
        }

        switch ($func) {
            case 'WFC':		// WLAN SSID	true
            case 'WFD':		// WLAN SSID und Key Löschen
            case 'WFK':		// WLAN Key
            case 'WFL':		// Stellt eine Lister der Verfügbaren Netzwerke zur Verfügung
            case 'WFR':		// WLAN Signalstärke in %	1-100
            case 'WFS':		// WLAN Verbindungsstatus	0-2
            case 'WGW':		// WLAN IP
            case 'WIP':		// WLAN Gateway
            case 'EGW':		// Ethernet IP
            case 'EIP':		// Ethernet Gateway
            case 'MAC1':	// MAC-Adresse WLAN Schnittstelle
            case 'MAC2':	// MAC-Adresse LAN Schnittstelle
            case 'ALA':		// Abrufen und Quittierung des aktuellen Alarms
                $r = true;
                break;
            default:
                break;
        }

        // $this->SendDebug(__FUNCTION__, 'func=' . $func . ' => ' . $this->bool2str($r), 0);
        return $r;
    }

    private function Enable4Ident($func)
    {
        $device_type = $this->ReadPropertyInteger('device_type');

        $r = false;

        if ($this->Use4Ident($func) == false) {
            return $r;
        }

        if ($device_type == self::$DEVICE_TYPE_TRIODFR_LS) {
            switch ($func) {
                case 'AB':		// Absperrung öffnen/schließen
                case 'PRF':		// Aktuell ausgewähltes Profil
                    $r = true;
                    break;
                default:
                    break;
            }
        }

        if ($device_type == self::$DEVICE_TYPE_SAFETECH) {
            switch ($func) {
                case 'AB':		// Absperrung öffnen/schließen
                case 'PRF':		// Profil setzen
                    $r = true;
                    break;
                default:
                    break;
            }
        }

        if ($device_type == self::$DEVICE_TYPE_SAFETECH_PLUS) {
            switch ($func) {
                case 'AB':		// Absperrung öffnen/schließen
                case 'PRF':		// Profil setzen
                    $r = true;
                    break;
                default:
                    break;
            }
        }

        if ($device_type == self::$DEVICE_TYPE_NEOSOFT_2500) {
            switch ($func) {
                case 'RMO':		// Regenerationsmodus	1-4 ( 1 Standard, 2 ECO, 3 Power, 4 Automatik)
                case 'RPD':		// Regenerationsintervall	1-3	Tag
                case 'RTM':		// Regerationsuhrzeit	0:00-23:59
                    $r = true;
                    break;
                default:
                    break;
            }
        }

        if ($device_type == self::$DEVICE_TYPE_NEOSOFT_5000) {
            switch ($func) {
                case 'RMO':		// Regenerationsmodus	1-4 ( 1 Standard, 2 ECO, 3 Power, 4 Automatik)
                    $r = true;
                    break;
                default:
                    break;
            }
        }

        switch ($func) {
            case 'BUZ':		// Buzzer On/Off bei Alarm	true/false
            case 'WFC':		// WLAN SSID	true
            case 'WFD':		// WLAN SSID und Key Löschen
            case 'WFK':		// WLAN Key
            case 'ALA':		// Quittieren des anliegenden Alarms	255
            case 'WRN':		// Quittieren der aktuellen Warnung	255
            case 'NOT':		// Quittieren der anliegenden Benachrichtigung	255
                $r = true;
                break;
            default:
                break;
        }

        // $this->SendDebug(__FUNCTION__, 'func=' . $func . ' => ' . $this->bool2str($r), 0);
        return $r;
    }
}
