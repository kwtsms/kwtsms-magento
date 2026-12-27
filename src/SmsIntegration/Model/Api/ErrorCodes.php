<?php
/**
 * kwtSMS API Error Codes.
 *
 * Maps gateway error codes to human-readable descriptions.
 * Used for logging, admin display, and troubleshooting failed SMS attempts.
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Model\Api;

class ErrorCodes
{
    /**
     * Error code to description mapping.
     *
     * @var array<string, string>
     */
    public const CODES = [
        'ERR001' => 'API is disabled on this account. Enable it at kwtsms.com > Account > API.',
        'ERR002' => 'A required parameter is missing. Check that username, password, sender, mobile, and message are all provided.',
        'ERR003' => 'Wrong API username or password. They are not your account mobile number and password.',
        'ERR004' => 'This account does not have API access. Contact kwtSMS support to enable it.',
        'ERR005' => 'kwtSMS did not accept the request. Contact kwtSMS support.',
        'ERR006' => 'No valid phone numbers. Make sure each number includes the country code (e.g., 965XXXXXXXX for Kuwait, not XXXXXXXX).',
        'ERR007' => 'Too many numbers in a single request (maximum 200). Split into smaller batches.',
        'ERR008' => 'This sender ID is banned or not found. Sender IDs are case sensitive ("Kuwait" is not the same as "KUWAIT"). Check your registered sender IDs at kwtsms.com.',
        'ERR009' => 'Message is empty. Provide a non-empty message text.',
        'ERR010' => 'Account balance is zero. Recharge credits at kwtsms.com.',
        'ERR011' => 'Insufficient balance for this send. Buy more credits at kwtsms.com.',
        'ERR012' => 'Message is too long (maximum 7 SMS parts). Shorten the message.',
        'ERR013' => 'Send queue is full (1000 messages). Wait a moment and try again.',
        'ERR019' => 'No delivery reports found for this message.',
        'ERR020' => 'Message ID does not exist. Make sure you saved the msg-id from the send response.',
        'ERR021' => 'No delivery report available for this message yet.',
        'ERR022' => 'Delivery reports are not ready yet. Try again after 24 hours.',
        'ERR023' => 'Unknown delivery report error. Contact kwtSMS support.',
        'ERR024' => 'Your IP address is not in the API whitelist. Add it at kwtsms.com > Account > API > IP Lockdown, or disable IP lockdown.',
        'ERR025' => 'Invalid phone number. Make sure the number includes the country code (e.g., 965XXXXXXXX for Kuwait, not XXXXXXXX).',
        'ERR026' => 'This country is not activated on your account. Contact kwtSMS support to enable the destination country.',
        'ERR027' => 'HTML tags are not allowed in the message. Remove any HTML content and try again.',
        'ERR028' => 'Sent to the same number too soon. Duplicate SMS protection is on for this account, so the whole request was rejected and nothing was charged. Wait for the account\'s window (10 seconds by default) before resending.',
        'ERR029' => 'Message ID does not exist or is incorrect.',
        'ERR030' => 'Message is stuck in the send queue with an error. Delete it at kwtsms.com > Queue to recover credits.',
        'ERR031' => 'Message rejected: bad language detected.',
        'ERR032' => 'Message rejected: spam detected.',
        'ERR033' => 'No active coverage found. Contact kwtSMS support.',
        'ERR034' => 'kwtSMS did not accept the request. Contact kwtSMS support.',
        'ERR035' => 'Daily international SMS limit reached.',
        'ERR036' => 'Emoji are not supported.',
        'ERR037' => 'HTTPS required. Use https://www.kwtsms.com/API/ (HTTPS). Plain http is refused from 2027-01-01.',
    ];

    /**
     * Get a human-readable description for an error code.
     *
     * @param string $code
     * @return string
     */
    public static function getDescription(string $code): string
    {
        return self::CODES[$code] ?? 'Unknown error code';
    }
}
