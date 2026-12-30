<?php

namespace App\Domain\Shared\Enums;

enum ErrorCode: string
{
    case VALIDATION_FAILED = 'VALIDATION_FAILED';
    case AUTH_REQUIRED = 'AUTH_REQUIRED';
    case AUTH_TOKEN_EXPIRED = 'AUTH_TOKEN_EXPIRED';
    case ACCOUNT_SUSPENDED = 'ACCOUNT_SUSPENDED';
    case FORBIDDEN = 'FORBIDDEN';
    case OTP_RATE_LIMITED = 'OTP_RATE_LIMITED';
    case OTP_INVALID = 'OTP_INVALID';
    case OTP_EXPIRED = 'OTP_EXPIRED';
    case OTP_ATTEMPTS_EXCEEDED = 'OTP_ATTEMPTS_EXCEEDED';
    case SEARCH_QUERY_TOO_SHORT = 'SEARCH_QUERY_TOO_SHORT';
    case UNKNOWN_FILTER = 'UNKNOWN_FILTER';
    case LISTING_NOT_FOUND = 'LISTING_NOT_FOUND';
    case LISTING_NOT_OWNED = 'LISTING_NOT_OWNED';
    case INVALID_STATUS_TRANSITION = 'INVALID_STATUS_TRANSITION';
    case CONTENT_VERSION_CONFLICT = 'CONTENT_VERSION_CONFLICT';
    case IMAGES_MIN_REQUIRED = 'IMAGES_MIN_REQUIRED';
    case IMAGE_LIMIT_EXCEEDED = 'IMAGE_LIMIT_EXCEEDED';
    case IMAGE_TOO_LARGE = 'IMAGE_TOO_LARGE';
    case IMAGE_INVALID_TYPE = 'IMAGE_INVALID_TYPE';
    case CONTACT_RATE_LIMITED = 'CONTACT_RATE_LIMITED';
    case REPORT_RATE_LIMITED = 'REPORT_RATE_LIMITED';
    case REPORT_DUPLICATE = 'REPORT_DUPLICATE';
    case RATE_LIMITED = 'RATE_LIMITED';
    case NOT_FOUND = 'NOT_FOUND';
    case METHOD_NOT_ALLOWED = 'METHOD_NOT_ALLOWED';
    case SERVER_ERROR = 'SERVER_ERROR';

    public function httpStatus(): int
    {
        return match ($this) {
            self::AUTH_REQUIRED, self::AUTH_TOKEN_EXPIRED => 401,
            self::ACCOUNT_SUSPENDED, self::FORBIDDEN, self::LISTING_NOT_OWNED => 403,
            self::LISTING_NOT_FOUND, self::NOT_FOUND => 404,
            self::METHOD_NOT_ALLOWED => 405,
            self::INVALID_STATUS_TRANSITION, self::CONTENT_VERSION_CONFLICT, self::REPORT_DUPLICATE => 409,
            self::IMAGE_TOO_LARGE => 413,
            self::IMAGE_INVALID_TYPE => 415,
            self::OTP_RATE_LIMITED, self::CONTACT_RATE_LIMITED, self::REPORT_RATE_LIMITED, self::RATE_LIMITED => 429,
            self::VALIDATION_FAILED,
            self::OTP_INVALID,
            self::OTP_EXPIRED,
            self::OTP_ATTEMPTS_EXCEEDED,
            self::SEARCH_QUERY_TOO_SHORT,
            self::UNKNOWN_FILTER,
            self::IMAGES_MIN_REQUIRED,
            self::IMAGE_LIMIT_EXCEEDED => 422,
            default => 500,
        };
    }

    public function internalCode(): string
    {
        return match ($this) {
            self::VALIDATION_FAILED => 'E-VAL-422',
            self::AUTH_REQUIRED => 'E-AUTH-401',
            self::AUTH_TOKEN_EXPIRED => 'E-AUTH-402',
            self::ACCOUNT_SUSPENDED => 'E-AUTH-403',
            self::FORBIDDEN => 'E-SYS-403',
            self::OTP_RATE_LIMITED => 'E-OTP-429',
            self::OTP_INVALID => 'E-OTP-422',
            self::OTP_EXPIRED => 'E-OTP-423',
            self::OTP_ATTEMPTS_EXCEEDED => 'E-OTP-424',
            self::SEARCH_QUERY_TOO_SHORT => 'E-SRCH-422',
            self::UNKNOWN_FILTER => 'E-SRCH-422-FILTER',
            self::LISTING_NOT_FOUND => 'E-LIST-404',
            self::LISTING_NOT_OWNED => 'E-LIST-403',
            self::INVALID_STATUS_TRANSITION => 'E-LIST-409',
            self::CONTENT_VERSION_CONFLICT => 'E-LIST-410',
            self::IMAGES_MIN_REQUIRED => 'E-LIST-422-IMG',
            self::IMAGE_LIMIT_EXCEEDED => 'E-MEDIA-422',
            self::IMAGE_TOO_LARGE => 'E-MEDIA-413',
            self::IMAGE_INVALID_TYPE => 'E-MEDIA-415',
            self::CONTACT_RATE_LIMITED => 'E-CNT-429',
            self::REPORT_RATE_LIMITED => 'E-RPT-429',
            self::REPORT_DUPLICATE => 'E-RPT-409',
            self::RATE_LIMITED => 'E-RATE-429',
            self::NOT_FOUND => 'E-SYS-404',
            self::METHOD_NOT_ALLOWED => 'E-SYS-405',
            self::SERVER_ERROR => 'E-SYS-500',
        };
    }

    public function message(): string
    {
        return (string) __('api.errors.'.$this->value);
    }
}
