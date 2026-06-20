<?php

namespace WPXERO\ExtenderX\Modules\SiteEnhancement\SiteModes;

use WPXERO\ExtenderX\Traits\Singleton;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shared renderer for the full-page site modes (Maintenance & Coming Soon).
 *
 * Produces a complete, self-contained HTML document with inlined CSS and JS,
 * because these pages are emitted through wp_die() where enqueued front-end
 * assets are not output.
 *
 * @since 1.0.0
 */
class SiteModeFullPage {
    use Singleton;

    /**
     * Build the full-page HTML.
     *
     * @param array<string, mixed> $args Render arguments (already sanitized by caller).
     */
    public function render(array $args): string {
        $args = wp_parse_args($args, [
            'body_class'    => 'xero-fullpage',
            'preset'        => 'gradient-purple',
            'icon'          => '🚀',
            'heading'       => '',
            'message'       => '',
            'footer_text'   => '',
            'bg_start'      => '#667eea',
            'bg_end'        => '#764ba2',
            'text_color'    => '#ffffff',
            'accent_color'  => '#ffffff',
            'logo_url'      => '',
            'bg_image_url'  => '',
            'countdown'     => '',
            'show_notify'   => false,
            'notify_text'   => '',
            'social_links'  => [],
            'custom_css'    => '',
            'show_progress' => false,
        ]);

        $countdown_ts = $args['countdown'] !== '' ? (int) strtotime((string) $args['countdown']) : 0;

        ob_start();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo esc_html(wp_strip_all_tags((string) $args['heading'])); ?></title>
    <style>
        :root {
            --xero-bg-start: <?php echo esc_html($args['bg_start']); ?>;
            --xero-bg-end: <?php echo esc_html($args['bg_end']); ?>;
            --xero-text: <?php echo esc_html($args['text_color']); ?>;
            --xero-accent: <?php echo esc_html($args['accent_color']); ?>;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            color: var(--xero-text);
            background: linear-gradient(135deg, var(--xero-bg-start) 0%, var(--xero-bg-end) 100%);
            <?php if ($args['bg_image_url'] !== ''): ?>
            background-image: linear-gradient(135deg, rgba(0,0,0,.45), rgba(0,0,0,.45)), url('<?php echo esc_url($args['bg_image_url']); ?>');
            background-size: cover;
            background-position: center;
            <?php endif; ?>
        }
        .xero-fp-container {
            width: 100%;
            max-width: 640px;
            text-align: center;
            animation: xeroFpIn .8s cubic-bezier(.16,1,.3,1) both;
        }
        .xero-fp-logo { max-height: 72px; width: auto; margin: 0 auto 28px; display: block; }
        .xero-fp-icon { font-size: 5rem; line-height: 1; margin-bottom: 24px; display: inline-block; animation: xeroFpFloat 3s ease-in-out infinite; }
        .xero-fp-container h1 { font-size: clamp(2rem, 6vw, 3.25rem); font-weight: 800; letter-spacing: -.02em; margin-bottom: 18px; }
        .xero-fp-container p.xero-fp-message { font-size: clamp(1rem, 2.4vw, 1.25rem); line-height: 1.7; opacity: .92; max-width: 32em; margin: 0 auto; }
        .xero-fp-countdown { display: flex; justify-content: center; gap: 14px; margin-top: 36px; flex-wrap: wrap; }
        .xero-fp-unit { min-width: 78px; }
        .xero-fp-unit .v {
            display: block; font-size: clamp(1.6rem, 5vw, 2.6rem); font-weight: 700;
            background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.22);
            border-radius: 14px; padding: 14px 10px; backdrop-filter: blur(8px); font-variant-numeric: tabular-nums;
        }
        .xero-fp-unit .l { display: block; margin-top: 8px; font-size: .72rem; letter-spacing: .14em; text-transform: uppercase; opacity: .85; }
        .xero-fp-progress { width: 100%; max-width: 340px; height: 5px; margin: 36px auto 0; background: rgba(255,255,255,.22); border-radius: 999px; overflow: hidden; }
        .xero-fp-progress span { display: block; height: 100%; background: var(--xero-accent); border-radius: 999px; animation: xeroFpLoad 2.4s ease-in-out infinite; }
        .xero-fp-notify { display: flex; gap: 10px; justify-content: center; margin-top: 32px; flex-wrap: wrap; }
        .xero-fp-notify input { flex: 1; min-width: 200px; max-width: 280px; padding: 13px 16px; border-radius: 12px; border: 1px solid rgba(255,255,255,.3); background: rgba(255,255,255,.12); color: var(--xero-text); font-size: 15px; }
        .xero-fp-notify input::placeholder { color: var(--xero-text); opacity: .65; }
        .xero-fp-notify button { padding: 13px 22px; border-radius: 12px; border: 0; cursor: pointer; font-size: 15px; font-weight: 600; background: var(--xero-accent); color: var(--xero-bg-end); transition: transform .15s ease, filter .15s ease; }
        .xero-fp-notify button:hover { transform: translateY(-1px); filter: brightness(1.05); }
        .xero-fp-notify .xero-fp-label { flex-basis: 100%; font-size: .85rem; opacity: .85; margin-bottom: 2px; }
        .xero-fp-social { display: flex; gap: 18px; justify-content: center; margin-top: 30px; flex-wrap: wrap; }
        .xero-fp-social a { color: var(--xero-text); opacity: .9; text-decoration: none; font-weight: 600; font-size: .92rem; border-bottom: 1px solid transparent; transition: border-color .15s ease; }
        .xero-fp-social a:hover { border-bottom-color: currentColor; }
        .xero-fp-footer { margin-top: 36px; font-size: .82rem; opacity: .75; }
        @keyframes xeroFpIn { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes xeroFpFloat { 0%,100% { transform: translateY(0); } 50% { transform: translateY(-12px); } }
        @keyframes xeroFpLoad { 0% { width: 8%; } 50% { width: 72%; } 100% { width: 96%; } }
        @media (prefers-reduced-motion: reduce) { * { animation: none !important; } }
        <?php if ($args['custom_css'] !== ''): ?>
        <?php echo wp_strip_all_tags((string) $args['custom_css']); // phpcs:ignore — custom CSS is admin-authored ?>
        <?php endif; ?>
    </style>
</head>
<body class="<?php echo esc_attr($args['body_class'] . ' xero-preset-' . sanitize_html_class((string) $args['preset'])); ?>">
    <div class="xero-fp-container">
        <?php if ($args['logo_url'] !== ''): ?>
            <img class="xero-fp-logo" src="<?php echo esc_url($args['logo_url']); ?>" alt="" />
        <?php elseif ($args['icon'] !== ''): ?>
            <div class="xero-fp-icon" aria-hidden="true"><?php echo esc_html((string) $args['icon']); ?></div>
        <?php endif; ?>

        <?php if ($args['heading'] !== ''): ?>
            <h1><?php echo esc_html((string) $args['heading']); ?></h1>
        <?php endif; ?>

        <?php if ($args['message'] !== ''): ?>
            <p class="xero-fp-message"><?php echo wp_kses_post((string) $args['message']); ?></p>
        <?php endif; ?>

        <?php if ($countdown_ts > 0): ?>
            <div class="xero-fp-countdown" data-deadline="<?php echo esc_attr((string) $countdown_ts); ?>">
                <div class="xero-fp-unit"><span class="v" data-days>00</span><span class="l"><?php esc_html_e('Days', 'extenderx'); ?></span></div>
                <div class="xero-fp-unit"><span class="v" data-hours>00</span><span class="l"><?php esc_html_e('Hours', 'extenderx'); ?></span></div>
                <div class="xero-fp-unit"><span class="v" data-minutes>00</span><span class="l"><?php esc_html_e('Minutes', 'extenderx'); ?></span></div>
                <div class="xero-fp-unit"><span class="v" data-seconds>00</span><span class="l"><?php esc_html_e('Seconds', 'extenderx'); ?></span></div>
            </div>
        <?php elseif (!empty($args['show_progress'])): ?>
            <div class="xero-fp-progress"><span></span></div>
        <?php endif; ?>

        <?php if (!empty($args['show_notify'])): ?>
            <form class="xero-fp-notify" onsubmit="return false;">
                <?php if ($args['notify_text'] !== ''): ?>
                    <span class="xero-fp-label"><?php echo esc_html((string) $args['notify_text']); ?></span>
                <?php endif; ?>
                <input type="email" placeholder="<?php esc_attr_e('Enter your email', 'extenderx'); ?>" aria-label="<?php esc_attr_e('Email address', 'extenderx'); ?>" />
                <button type="button" onclick="var e=this.parentNode.querySelector('input').value;if(e){window.location.href='mailto:<?php echo esc_js(get_option('admin_email')); ?>?subject='+encodeURIComponent('Notify me')+'&body='+encodeURIComponent(e);}"><?php esc_html_e('Notify Me', 'extenderx'); ?></button>
            </form>
        <?php endif; ?>

        <?php if (!empty($args['social_links']) && is_array($args['social_links'])): ?>
            <div class="xero-fp-social">
                <?php foreach ($args['social_links'] as $link):
                    $url   = isset($link['url']) ? esc_url((string) $link['url']) : '';
                    $label = isset($link['label']) ? esc_html((string) $link['label']) : '';
                    if ($url === '' || $label === '') { continue; }
                ?>
                    <a href="<?php echo $url; // already escaped ?>" target="_blank" rel="noopener noreferrer"><?php echo $label; ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($args['footer_text'] !== ''): ?>
            <div class="xero-fp-footer"><?php echo wp_kses_post((string) $args['footer_text']); ?></div>
        <?php endif; ?>
    </div>

    <?php if ($countdown_ts > 0): ?>
    <script>
        (function () {
            var box = document.querySelector('.xero-fp-countdown');
            if (!box) return;
            var deadline = parseInt(box.getAttribute('data-deadline'), 10) * 1000;
            var els = {
                days: box.querySelector('[data-days]'),
                hours: box.querySelector('[data-hours]'),
                minutes: box.querySelector('[data-minutes]'),
                seconds: box.querySelector('[data-seconds]')
            };
            function pad(n) { return (n < 10 ? '0' : '') + n; }
            function tick() {
                var diff = Math.max(0, deadline - Date.now());
                var s = Math.floor(diff / 1000);
                els.days.textContent = pad(Math.floor(s / 86400));
                els.hours.textContent = pad(Math.floor((s % 86400) / 3600));
                els.minutes.textContent = pad(Math.floor((s % 3600) / 60));
                els.seconds.textContent = pad(s % 60);
                if (diff <= 0) { clearInterval(timer); }
            }
            tick();
            var timer = setInterval(tick, 1000);
        })();
    </script>
    <?php endif; ?>
</body>
</html>
<?php
        return (string) ob_get_clean();
    }
}
