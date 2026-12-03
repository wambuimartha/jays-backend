<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{{ $title ?? 'JAYS Homely' }}</title>
</head>
<body style="margin:0; padding:0; background-color:#F7F1E7; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; color:#2D302D;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F7F1E7; padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px; background-color:#FFFFFF; border:1px solid #E4DCCD; border-radius:16px; overflow:hidden; box-shadow:0 4px 18px rgba(41, 76, 64, 0.06);">
          <!-- Header with Logo -->
          <tr>
            <td style="background-color:#294C40; padding:24px 28px; text-align:left;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                <tr>
                  <td style="vertical-align:middle; width:64px;">
                    @if(isset($message) && file_exists(public_path('images/jays-homely-logo-white.png')))
                      <img src="{{ $message->embed(public_path('images/jays-homely-logo-white.png')) }}" alt="JAYS Homely" width="60" style="display:block; height:auto; border:0; background:transparent;">
                    @elseif(isset($message) && file_exists(public_path('images/jays-homely-logo.png')))
                      <img src="{{ $message->embed(public_path('images/jays-homely-logo.png')) }}" alt="JAYS Homely" width="60" style="display:block; height:auto; border:0; background:transparent;">
                    @endif
                  </td>
                  <td style="vertical-align:middle; padding-left:14px;">
                    <h1 style="margin:0; font-family:Georgia, 'Times New Roman', serif; font-size:22px; font-weight:700; color:#FFFFFF; letter-spacing:0.2px;">
                      JAYS Homely
                    </h1>
                    <p style="margin:4px 0 0; font-size:13px; color:#DDE5D9;">
                      {{ $subtitle ?? 'More Than a Stay. A Shared Life.' }}
                    </p>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Main Body -->
          <tr>
            <td style="padding:28px 28px 24px; font-size:15px; line-height:1.65; color:#2D302D;">
              {!! $bodyHtml !!}
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="background-color:#FBF8F3; border-top:1px solid #E4DCCD; padding:18px 28px; font-size:12px; color:#6B6F69; line-height:1.6;">
              <strong style="color:#294C40;">The JAYS Homely Team</strong><br>
              <a href="mailto:info@jayshomely.com" style="color:#A85A38; text-decoration:none;">info@jayshomely.com</a>
              <span style="color:#C8C1B4;"> · </span>
              <span>More Than a Stay. A Shared Life.</span>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
