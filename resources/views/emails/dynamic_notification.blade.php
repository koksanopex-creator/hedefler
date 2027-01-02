<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subject ?? config('app.name', 'Köksan Hedefler Portalı') }}</title>
</head>
<body style="margin:0; padding:0; background-color:#edf2f7; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#334155; -webkit-text-size-adjust:100%;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#edf2f7; padding:28px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; width:100%;">
                    <!-- Üst Başlık -->
                    <tr>
                        <td align="center" style="padding:0 0 18px 0;">
                            <a href="{{ url('/') }}" style="color:#1e293b; font-size:19px; font-weight:700; text-decoration:none; letter-spacing:-0.01em;">
                                {{ config('app.name', 'Köksan Hedefler Portalı') }}
                            </a>
                        </td>
                    </tr>

                    <!-- Ana Kart -->
                    <tr>
                        <td style="background-color:#ffffff; border-radius:8px; border:1px solid #e2e8f0; padding:32px 32px 28px 32px; box-shadow:0 1px 3px rgba(15,23,42,0.06);">
                            <!-- Şablon Gövdesi (Bildirim Şablonlarından Birebir) -->
                            <div style="font-size:15px; line-height:1.65; color:#1e293b; word-break:break-word;">
                                {!! $body !!}
                            </div>

                            @if(!empty($actionUrl))
                                <!-- Aksiyon Butonu -->
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:26px 0 8px 0;">
                                    <tr>
                                        <td align="center">
                                            <a href="{{ $actionUrl }}" target="_blank" rel="noopener"
                                               style="display:inline-block; background-color:#1e293b; color:#ffffff; font-size:14px; font-weight:600; text-decoration:none; padding:11px 24px; border-radius:6px;">
                                                Sisteme Git
                                            </a>
                                        </td>
                                    </tr>
                                </table>

                                <!-- Yedek Bağlantı -->
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:22px; border-top:1px solid #e2e8f0; padding-top:16px;">
                                    <tr>
                                        <td style="font-size:12px; line-height:1.55; color:#64748b; word-break:break-all;">
                                            "Sisteme Git" butonuna tıklamakta sorun yaşıyorsanız aşağıdaki bağlantıyı kopyalayıp tarayıcınıza yapıştırabilirsiniz:<br>
                                            <a href="{{ $actionUrl }}" style="color:#4f46e5; text-decoration:underline;">{{ $actionUrl }}</a>
                                        </td>
                                    </tr>
                                </table>
                            @endif
                        </td>
                    </tr>

                    <!-- Alt Bilgi -->
                    <tr>
                        <td align="center" style="padding:20px 12px 0 12px; font-size:12px; color:#94a3b8;">
                            &copy; {{ date('Y') }} {{ config('app.name', 'Köksan Hedefler Portalı') }}. Tüm hakları saklıdır.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
