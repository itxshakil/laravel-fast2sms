<?php

declare(strict_types=1);

namespace Shakil\Fast2sms\Enums;

enum ResponseType: string
{
    case Sms = 'sms';
    case WalletBalance = 'wallet';
    case DltManager = 'dlt_manager';
    case WhatsApp = 'whatsapp';
    case Generic = 'generic';

    /**
     * The response type a Fast2SMS endpoint replies with.
     */
    public static function fromPath(string $path): self
    {
        return match (true) {
            str_contains($path, '/whatsapp') => self::WhatsApp,
            $path === '/wallet' => self::WalletBalance,
            $path === '/bulkV2', str_starts_with($path, '/otp/') => self::Sms,
            $path === '/dlt_manager' => self::DltManager,
            default => self::Generic,
        };
    }
}
