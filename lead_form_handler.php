<?php
if(!defined("B_PROLOG_INCLUDED")||B_PROLOG_INCLUDED!==true)die();

date_default_timezone_set('Etc/GMT-5');
/**
 * Bitrix vars
 *
 * @var array $arParams
 * @var array $arResult
 * @var CBitrixComponent $this
 * @global CMain $APPLICATION
 * @global CUser $USER
 */
use Bitrix\Main\Config\Option;
use Bitrix\Main\Application;
use Bitrix\Main\Web\Uri;

/* ----- ЛОГ ФАЙЛ ДЛЯ ОТЛАДКИ ----- */
if (!defined("LOG_FILENAME")) {
    define("LOG_FILENAME", $_SERVER["DOCUMENT_ROOT"]."/upload/b24_debug.log");
}

/* ----- Источник вебхука Bitrix24 (БАЗА, БЕЗ МЕТОДА) ----- */
if (!defined('B24_WEBHOOK_BASE')) {
    $envWebhook = (string)getenv('B24_WEBHOOK_BASE');
    $optionWebhook = Option::get('main', 'b24_webhook_base', '');
    define('B24_WEBHOOK_BASE', $envWebhook !== '' ? $envWebhook : $optionWebhook);
}

$arResult["PARAMS_HASH"] = md5(serialize($arParams).$this->GetTemplateName());

$arParams["USE_CAPTCHA"] = (($arParams["USE_CAPTCHA"] != "N" && !$USER->IsAuthorized()) ? "Y" : "N");
$arParams["EVENT_NAME"] = trim($arParams["EVENT_NAME"]);
if($arParams["EVENT_NAME"] == '')
    $arParams["EVENT_NAME"] = "FEEDBACK_FORM";
$arParams["EMAIL_TO"] = trim($arParams["EMAIL_TO"]);
if($arParams["EMAIL_TO"] == '')
    $arParams["EMAIL_TO"] = COption::GetOptionString("main", "email_from");
$arParams["OK_TEXT"] = trim($arParams["OK_TEXT"]);
if($arParams["OK_TEXT"] == '')
    $arParams["OK_TEXT"] = GetMessage("MF_OK_MESSAGE");

/* ---------------------- Bitrix24 CRM helpers ---------------------- */
if (!function_exists('b24_base_url_sanitize')) {
    function b24_base_url_sanitize(string $url): string
    {
        if (preg_match('~^https?://[^/]+/rest/\d+/[a-zA-Z0-9]+/?~', $url, $m)) {
            return rtrim($m[0], '/').'/';
        }
        return rtrim($url, '/').'/';
    }
}

if (!function_exists('b24_request')) {
    function b24_request(string $baseUrl, string $method, array $payload): array
    {
        $baseUrl = b24_base_url_sanitize($baseUrl);
        $url = $baseUrl . $method . '.json';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_POSTFIELDS     => $payload, // скобочная форма полей
        ]);
        $raw    = curl_exec($ch);
        $errno  = curl_errno($ch);
        $errstr = curl_error($ch);
        $code   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $body = [];
        if ($raw !== false) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) { $body = $decoded; }
        }

        AddMessage2Log("B24 REQUEST method={$method} http={$code} errno={$errno} err={$errstr}", 'b24');
        AddMessage2Log("B24 RESPONSE body=".print_r($body, true), 'b24');

        return [
            'http_code' => $code,
            'errno'     => $errno,
            'error'     => $errstr,
            'body'      => $body,
            'raw'       => $raw,
        ];
    }
}

if (!function_exists('b24_normalize_phone')) {
    function b24_normalize_phone(?string $phone): string
    {
        $d = preg_replace('/\D+/', '', (string)$phone);
        if ($d === null) { return (string)$phone; }
        if ($d === '')   { return ''; }

        // 8XXXXXXXXXX -> 7XXXXXXXXXX
        if (strlen($d) === 11 && $d[0] === '8') {
            $d = '7'.substr($d, 1);
        }
        // 10 цифр -> РФ
        if (strlen($d) === 10) {
            $d = '7'.$d;
        }
        // Возвращаем с плюсом — Bitrix24 корректно принимает
        if ($d[0] !== '+') {
            $d = '+'.$d;
        }
        return $d;
    }
}

if (!function_exists('b24_parse_utm')) {
    function b24_parse_utm(?string $utmQuery): array
    {
        $result = [
            'UTM_SOURCE'  => '',
            'UTM_MEDIUM'  => '',
            'UTM_CAMPAIGN'=> '',
            'UTM_TERM'    => '',
            'UTM_CONTENT' => '',
        ];
        if (!empty($utmQuery) && $utmQuery !== 'Без меток') {
            $q = [];
            parse_str(ltrim($utmQuery, '?'), $q);
            $result['UTM_SOURCE']   = isset($q['utm_source'])  ? (string)$q['utm_source']  : '';
            $result['UTM_MEDIUM']   = isset($q['utm_medium'])  ? (string)$q['utm_medium']  : '';
            $result['UTM_CAMPAIGN'] = isset($q['utm_campaign'])? (string)$q['utm_campaign']: '';
            $result['UTM_TERM']     = isset($q['utm_term'])    ? (string)$q['utm_term']    : '';
            $result['UTM_CONTENT']  = isset($q['utm_content']) ? (string)$q['utm_content'] : '';
        }
        return $result;
    }
}
/* ------------------------------------------------------------------ */

if($_SERVER["REQUEST_METHOD"] == "POST" && $_REQUEST["submit"] <> '' && (!isset($_REQUEST["PARAMS_HASH"]) || $arResult["PARAMS_HASH"] === $_REQUEST["PARAMS_HASH"]))
{
    $arResult["ERROR_MESSAGE"] = array();

    if(check_bitrix_sessid())
    {
        if(empty($arParams["REQUIRED_FIELDS"]) || !in_array("NONE", $arParams["REQUIRED_FIELDS"]))
        {
            if((empty($arParams["REQUIRED_FIELDS"]) || in_array("COMPANY", $arParams["REQUIRED_FIELDS"])) && strlen($_POST["user_company"]) <= 1)
                $arResult["ERROR_MESSAGE"][] = GetMessage("MF_REQ_COMPANY");
            if((empty($arParams["REQUIRED_FIELDS"]) || in_array("NAME", $arParams["REQUIRED_FIELDS"])) && strlen($_POST["user_name"]) <= 1)
                $arResult["ERROR_MESSAGE"][] = GetMessage("MF_REQ_NAME");
            if((empty($arParams["REQUIRED_FIELDS"]) || in_array("POSITION", $arParams["REQUIRED_FIELDS"])) && strlen($_POST["user_position"]) <= 1)
                $arResult["ERROR_MESSAGE"][] = GetMessage("MF_REQ_POSITION");
            if((empty($arParams["REQUIRED_FIELDS"]) || in_array("EMAIL", $arParams["REQUIRED_FIELDS"])) && strlen($_POST["user_email"]) <= 1)
                $arResult["ERROR_MESSAGE"][] = GetMessage("MF_REQ_EMAIL");
            if((empty($arParams["REQUIRED_FIELDS"]) || in_array("PHONE", $arParams["REQUIRED_FIELDS"])) && strlen($_POST["user_phone"]) <= 1)
                $arResult["ERROR_MESSAGE"][] = GetMessage("MF_REQ_PHONE");
            if((empty($arParams["REQUIRED_FIELDS"]) || in_array("MESSAGE", $arParams["REQUIRED_FIELDS"])) && strlen($_POST["MESSAGE"]) <= 3)
                $arResult["ERROR_MESSAGE"][] = GetMessage("MF_REQ_MESSAGE");
        }
        if(strlen($_POST["user_email"]) > 1 && !check_email($_POST["user_email"]))
            $arResult["ERROR_MESSAGE"][] = GetMessage("MF_EMAIL_NOT_VALID");

        if(empty($arResult["ERROR_MESSAGE"]))
        {
            function getCaptcha($SecretKey)
            {
                $Response = file_get_contents("https://www.google.com/recaptcha/api/siteverify?secret=6LdjnKQUAAAAAM25mMfmNEac5nDlp0JeYOE7TrpG&response=$SecretKey");
                $Return = json_decode($Response);
                return $Return;
            }

            if ($arParams['GOOGLE_RECAPTCHA'] == 'Y')
            {
                $Return = getCaptcha($_REQUEST["g-recaptcha-response"]);
            }
            else
            {
                $Return = (object) ['success'=>true,'scope'=>0.6];
            }

            $CUR_URL = 'http' . ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off') ? 's' : '') . '://';

            if(!empty($_SERVER["HTTP_REFERER"])) $CUR_URL = $_SERVER["HTTP_REFERER"];

            if(empty($_SERVER["HTTP_REFERER"]))
            {
                $CUR_URL = $CUR_URL . $_SERVER['SERVER_NAME'] . $_SERVER['REQUEST_URI'];
            }

            if($arParams["PAGE"]) $CUR_URL = $arParams["PAGE"];

            if(empty($_SERVER["HTTP_REFERER"]))
            {
                if($_SERVER["HTTPS"] == 'On') $http = 'https://'; else $http = 'http://';
            }

            $ref_page = $CUR_URL;

            $utm_soruce = stristr($ref_page, '?');
            $positionUTM = strpos($ref_page, "?");
            $ref_page=substr($ref_page, 0, $positionUTM);

            if(!empty($utm_soruce))
                $utm_soruce = $utm_soruce;
            else $utm_soruce = 'Без меток';

            if($Return->success == true && $Return->scope >= 0)
            {
                $request = Application::getInstance()->getContext()->getRequest();
                $uriString = $request->getRequestUri();
                $uri = new Uri("/success/");
                $uri->addParams(array("success" => $arResult["PARAMS_HASH"]));
                $redirectUrl = $uri->getUri();

                if(CModule::IncludeModule("iblock"))
                {
                    $el = new CIBlockElement;

                    $arProperties = Array (
                        "phone" => $_REQUEST["user_phone"],
                        "page" => $CUR_URL,
                        'utm'  => $utm_soruce,
                    );

                    if(!empty($_REQUEST['dos']))   { $arProperties['dos'] = $_REQUEST['dos']; }
                    if(!empty($_REQUEST['ned']))   { $arProperties['ned'] = $_REQUEST['ned']; }
                    if(!empty($_REQUEST['oze']))   { $arProperties['oze'] = $_REQUEST['oze']; }
                    if(!empty($_REQUEST['doctor'])){ $arProperties['doctor'] = $_REQUEST['doctor']; }

                    $arLoadProductArray = Array(
                        "IBLOCK_ID" => $arParams['IBLOCK_ID'],
                        "PROPERTY_VALUES" => $arProperties,
                        "ACTIVE" => "Y",
                        "NAME" => $_REQUEST["user_name"]
                    );

                    if(!empty($_REQUEST['MESSAGE']))    { $arLoadProductArray['PREVIEW_TEXT'] = $_REQUEST['MESSAGE']; }
                    if(!empty($_REQUEST['doctor_code'])){ $arLoadProductArray['CODE'] = $_REQUEST['doctor_code']; }

                    $PRODUCT_ID = $el->Add($arLoadProductArray);
                }

                /* -------- Bitrix24: создание лида (ХАРДКОД ВЕБХУКА) -------- */
                $b24LeadId = null;
                $b24Error  = null;

                $b24BaseUrl = B24_WEBHOOK_BASE;
                AddMessage2Log('B24 webhook configured: '.($b24BaseUrl !== '' ? 'YES' : 'NO'), 'b24');

                // Готовим поля
                $utmParsed   = b24_parse_utm($utm_soruce);

                $nameRaw     = (string)($_REQUEST["user_name"] ?? '');
                $phoneRaw    = (string)($_REQUEST["user_phone"] ?? '');
                $leadPhone   = b24_normalize_phone($phoneRaw);

                // ДОРАБОТКА: телефон добавляем в TITLE
                $leadTitle = 'Заявка с сайта ' .
                    (isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'unknown') .
                    ($leadPhone !== '' ? ' | ' . $leadPhone : '');

                $commentsParts = [];
                if (!empty($_REQUEST["MESSAGE"])) { $commentsParts[] = "Сообщение: " . $_REQUEST["MESSAGE"]; }
                if (!empty($CUR_URL))            { $commentsParts[] = "Страница: " . $CUR_URL; }
                if (!empty($_REQUEST['doctor'])) { $commentsParts[] = "Врач: " . $_REQUEST['doctor']; }
                if (!empty($_REQUEST['dos']))    { $commentsParts[] = "ДОС: " . $_REQUEST['dos']; }
                if (!empty($_REQUEST['ned']))    { $commentsParts[] = "НЭД: " . $_REQUEST['ned']; }
                if (!empty($_REQUEST['oze']))    { $commentsParts[] = "ОЗЭ: " . $_REQUEST['oze']; }
                $utmParsedArray = $utmParsed;
                if (!empty($utmParsedArray['UTM_SOURCE']) || !empty($utmParsedArray['UTM_MEDIUM']) || !empty($utmParsedArray['UTM_CAMPAIGN']) || !empty($utmParsedArray['UTM_TERM']) || !empty($utmParsedArray['UTM_CONTENT'])) {
                    $commentsParts[] = "UTM: source={$utmParsedArray['UTM_SOURCE']}, medium={$utmParsedArray['UTM_MEDIUM']}, campaign={$utmParsedArray['UTM_CAMPAIGN']}, term={$utmParsedArray['UTM_TERM']}, content={$utmParsedArray['UTM_CONTENT']}";
                }
                $comments = implode("\n", $commentsParts);

                // Явно скобочная форма POST полей
                $payload = [
                    'fields[TITLE]'                    => $leadTitle,
                    'fields[NAME]'                     => $nameRaw,
                    'fields[SOURCE_ID]'                => 'WEB',
                    'fields[OPENED]'                   => 'Y',
                    'fields[COMMENTS]'                 => $comments,

                    'fields[PHONE][0][VALUE]'          => $leadPhone,
                    'fields[PHONE][0][VALUE_TYPE]'     => 'WORK',

                    'fields[UTM_SOURCE]'               => $utmParsedArray['UTM_SOURCE'],
                    'fields[UTM_MEDIUM]'               => $utmParsedArray['UTM_MEDIUM'],
                    'fields[UTM_CAMPAIGN]'             => $utmParsedArray['UTM_CAMPAIGN'],
                    'fields[UTM_TERM]'                 => $utmParsedArray['UTM_TERM'],
                    'fields[UTM_CONTENT]'              => $utmParsedArray['UTM_CONTENT'],

                    'params[REGISTER_SONET_EVENT]'     => 'Y',
                ];

                if (!empty($_REQUEST["user_email"])) {
                    $payload['fields[EMAIL][0][VALUE]']      = (string)$_REQUEST["user_email"];
                    $payload['fields[EMAIL][0][VALUE_TYPE]'] = 'WORK';
                }

                if ($b24BaseUrl === '') {
                    AddMessage2Log('B24 lead add skipped: webhook base is empty', 'b24');
                    $b24Error = 'Bitrix24 webhook not configured';
                } else {
                    // Логируем ключевые поля
                    AddMessage2Log("B24 OUT NAME={$nameRaw} PHONE={$leadPhone} TITLE={$leadTitle}", 'b24');

                    $resp = b24_request($b24BaseUrl, 'crm.lead.add', $payload);

                    if (!empty($resp['errno']) || (isset($resp['body']['error']) && $resp['body']['error'])) {
                        AddMessage2Log(
                            'B24 lead add ERROR | http='.$resp['http_code'].' | errno='.$resp['errno'].' | err='.$resp['error'].' | body='.print_r($resp['body'], true),
                            'b24'
                        );
                        $b24Error = $resp['body']['error_description'] ?? ($resp['body']['error'] ?? ('HTTP '.$resp['http_code'].' CURL '.$resp['errno'].' '.$resp['error']));
                    } else {
                        $leadId = (int)($resp['body']['result'] ?? 0);
                        if ($leadId > 0) {
                            $b24LeadId = $leadId;
                            AddMessage2Log('B24 lead created: ID='.$leadId, 'b24');
                        } else {
                            AddMessage2Log('B24 lead add: empty result | body='.print_r($resp['body'], true), 'b24');
                            $b24Error = 'Empty result from Bitrix24';
                        }
                    }
                }
                /* -------- /Bitrix24: создание лида -------- */

                $arFields = Array(
                    "PAGE"        =>  $CUR_URL,
                    "LINK_PAGE"   => $arParams['LINK_PAGE'],
                    "UTM_SOURCE"  => $utm_soruce,
                    "AUTHOR"      => $_REQUEST["user_name"],
                    "AUTHOR_PHONE"=> $_REQUEST["user_phone"],
                    "DOCTOR"      => $_REQUEST['doctor'],
                    "DOS"         => $_REQUEST['dos'],
                    "NED"         => $_REQUEST['ned'],
                    "OZE"         => $_REQUEST['oze'],
                    "TEXT"        => $_REQUEST["MESSAGE"],
                    'ERROR'       => isset($el) ? $el->LAST_ERROR : '',
                    "DOCTOR_NAME" => $_REQUEST['doctor_name'],
                    "B24_LEAD_ID" => $b24LeadId,
                    "B24_ERROR"   => $b24Error,
                );

                $textBot = "🔔Новая заявка🔔\r\nФИО:{$arFields['AUTHOR']} \r\n \r\nТелефон:{$arFields['AUTHOR_PHONE']} \r\nСсылка на страницу:{$arFields['PAGE']}";

                $replyMarkup = json_encode([
                    'inline_keyboard' => [
                        [
                            [
                                'text' => 'Спам',
                                'callback_data' => 'lead:spam',
                            ],
                            [
                                'text' => 'Лид',
                                'callback_data' => 'lead:valid',
                            ],
                        ],
                    ],
                ], JSON_UNESCAPED_UNICODE);

                $telegramBotToken = (string)(getenv('TELEGRAM_BOT_TOKEN') ?: Option::get('main', 'telegram_bot_token', ''));
                $telegramChatId   = (string)(getenv('TELEGRAM_CHAT_ID') ?: Option::get('main', 'telegram_chat_id', ''));

                if ($telegramBotToken === '' || $telegramChatId === '') {
                    AddMessage2Log('Telegram send skipped: missing bot token or chat id', 'telegram');
                } else {
                    $telegramUrl = "https://api.telegram.org/bot{$telegramBotToken}/sendMessage";

                    $curl = curl_init();
                    curl_setopt_array(
                        $curl,
                        [
                            CURLOPT_URL => $telegramUrl,
                            CURLOPT_POST => TRUE,
                            CURLOPT_RETURNTRANSFER => TRUE,
                            CURLOPT_TIMEOUT => 10,
                            CURLOPT_POSTFIELDS => [
                                'chat_id' => $telegramChatId,
                                'text' => $textBot,
                                'reply_markup' => $replyMarkup,
                            ],
                        ]
                    );

                    $curlResult = curl_exec($curl);
                    if ($curlResult === false) {
                        AddMessage2Log('Telegram send failed: '.curl_error($curl), 'telegram');
                    }
                    curl_close($curl);
                }

                if(!empty($arParams["EVENT_MESSAGE_ID"]))
                {
                    foreach($arParams["EVENT_MESSAGE_ID"] as $v) if(IntVal($v) > 0)
                    {
                        CEvent::Send($arParams["EVENT_NAME"], SITE_ID, $arFields, "N", IntVal($v));
                    }
                }
                else
                {
                    CEvent::Send($arParams["EVENT_NAME"], SITE_ID, $arFields);
                }

                $_SESSION["MF_NAME"]  = htmlspecialcharsbx($_REQUEST["user_name"]);
                $_SESSION["MF_EMAIL"] = htmlspecialcharsbx($_REQUEST["user_email"]);
                $_SESSION["MF_PHONE"] = htmlspecialcharsbx($_REQUEST["user_phone"]);

                LocalRedirect("{$redirectUrl}#formMerPoint");

           }
            else
            {
                $arResult["ERROR_MESSAGE"][] = 'Вы не прошли рекаптчу. Попробуйте обновить страницу и попробовать еще раз.';
            }
        }

        $arResult["MESSAGE"] = htmlspecialcharsbx($_REQUEST["MESSAGE"]);
        $arResult["AUTHOR_NAME"] = htmlspecialcharsbx($_REQUEST["user_name"]);
        $arResult["AUTHOR_EMAIL"] = htmlspecialcharsbx($_REQUEST["user_email"]);
        $arResult["AUTHOR_PHONE"] = htmlspecialcharsbx($_REQUEST["user_phone"]);
    }
    else
    {
        $arResult["ERROR_MESSAGE"][] = GetMessage("MF_SESS_EXP");
    }
}
elseif($_REQUEST["success"] == $arResult["PARAMS_HASH"])
{
    $arResult["OK_MESSAGE"] = $arParams["OK_TEXT"];
}

if(empty($arResult["ERROR_MESSAGE"]))
{
    if($USER->IsAuthorized())
    {
        $arResult["AUTHOR_NAME"] = $USER->GetFormattedName(false);
        $arResult["AUTHOR_EMAIL"] = htmlspecialcharsbx($USER->GetEmail());
    }
    else
    {
        if(strlen($_SESSION["MF_NAME"]) > 0)
            $arResult["AUTHOR_NAME"] = htmlspecialcharsbx($_SESSION["MF_NAME"]);
        if(strlen($_SESSION["MF_EMAIL"]) > 0)
            $arResult["AUTHOR_EMAIL"] = htmlspecialcharsbx($_SESSION["MF_EMAIL"]);
        if(strlen($_SESSION["MF_COMPANY"]) > 0)
            $arResult["COMPANY"] = htmlspecialcharsbx($_SESSION["MF_COMPANY"]);
        if(strlen($_SESSION["MF_POSITION"]) > 0)
            $arResult["POSITION"] = htmlspecialcharsbx($_SESSION["MF_POSITION"]);
        if(strlen($_SESSION["MF_SOURCE"]) > 0)
            $arResult["SOURCE"] = htmlspecialcharsbx($_SESSION["MF_SOURCE"]);
    }
}

if($arParams["USE_CAPTCHA"] == "Y") $arResult["capCode"] =  htmlspecialcharsbx($APPLICATION->CaptchaGetCode());

$this->IncludeComponentTemplate();
