<?php

/**
 * Template para el feed de Instagram
 *
 * Variables disponibles:
 * @var array $profile - Información del perfil
 * @var array $posts - Array de posts
 */

if (!defined('ABSPATH')) {
    exit;
}

// Obtener opciones de personalización
$border_radius = get_option('instagram_feed_border_radius', 8);
$overlay_color = get_option('instagram_feed_overlay_color', '#000000');
$overlay_opacity = get_option('instagram_feed_overlay_opacity', 0.8);
$header_bg = get_option('instagram_feed_header_bg', '#f5f5f5');
$header_border = get_option('instagram_feed_header_border', '#dddddd');
$header_padding = get_option('instagram_feed_header_padding', 20);
$text_color = get_option('instagram_feed_text_color', '#333333');
$display_mode = get_option('instagram_feed_display_mode', 'grid');
$show_header = get_option('instagram_feed_show_header', true);
$style = get_option('instagram_feed_style', 'classic');
$hover_effect = get_option('instagram_feed_hover_effect', true);
$show_more_button = get_option('instagram_feed_show_more_button', true);

// URL del perfil de Instagram desde la API
$profile_url = isset($profile['link']) ? $profile['link'] : 'https://www.instagram.com/' . $profile['username'] . '/';

// Convertir hex a RGB para el overlay con opacidad
$rgb = Instagram_Feed_Helpers::hex_to_rgb($overlay_color);
$overlay_rgba = 'rgba(' . $rgb[0] . ',' . $rgb[1] . ',' . $rgb[2] . ',' . $overlay_opacity . ')';

// Iconos del estilo moderno (SVG en línea, sin dependencias)
$icon_svg = array(
    'instagram' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>',
    'VIDEO' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>',
    'CAROUSEL_ALBUM' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg>',
);

// En carrusel se duplican los posts para el bucle infinito; las copias se ocultan a lectores de pantalla
$items = $posts;
if ($display_mode === 'carousel') {
    foreach ($posts as $post) {
        $items[] = $post + array('_clone' => true);
    }
}
?>

<style>
    .instagram-post {
        border-radius:
            <?php echo intval($border_radius); ?>
            px
    }

    .instagram-post-overlay {
        background-color:
            <?php echo esc_attr($overlay_rgba); ?>
    }

    .instagram-feed-style-classic .instagram-feed-header {
        background:
            <?php echo esc_attr($header_bg); ?>
        ;
        border-color:
            <?php echo esc_attr($header_border); ?>
        ;
        padding:
            <?php echo intval($header_padding); ?>
            px
    }

    .instagram-profile-name,
    .instagram-profile-name a,
    .instagram-profile-username,
    .instagram-profile-username a,
    .instagram-profile-stats {
        color:
            <?php echo esc_attr($text_color); ?>
    }
</style>

<div class="instagram-feed-container instagram-feed-<?php echo esc_attr($display_mode); ?> instagram-feed-style-<?php echo esc_attr($style); ?><?php echo $hover_effect ? '' : ' instagram-feed-no-hover'; ?>">
    <?php if ($show_header && $style === 'modern'): ?>
        <!-- Header del perfil (moderno) -->
        <div class="instagram-feed-header">
            <?php if (!empty($profile['profile_picture_url'])): ?>
                <a href="<?php echo esc_url($profile_url); ?>" target="_blank" rel="noopener noreferrer" class="instagram-profile-pic-ring">
                    <img class="instagram-profile-pic" src="<?php echo esc_url($profile['profile_picture_url']); ?>"
                        alt="<?php echo esc_attr($profile['username']); ?>" width="64" height="64" loading="lazy" />
                </a>
            <?php endif; ?>
            <div class="instagram-profile-info">
                <h2 class="instagram-profile-name">
                    <a href="<?php echo esc_url($profile_url); ?>" target="_blank" rel="noopener noreferrer">
                        <?php echo esc_html(!empty($profile['name']) ? $profile['name'] : $profile['username']); ?>
                    </a>
                </h2>
                <p class="instagram-profile-username">@<?php echo esc_html($profile['username']); ?></p>
                <p class="instagram-profile-stats">
                    <?php if (isset($profile['media_count'])): ?>
                        <span><strong><?php echo esc_html(number_format_i18n($profile['media_count'])); ?></strong> publicaciones</span>
                    <?php endif; ?>
                    <?php if (isset($profile['followers_count'])): ?>
                        <span><strong><?php echo esc_html(number_format_i18n($profile['followers_count'])); ?></strong> seguidores</span>
                    <?php endif; ?>
                </p>
            </div>
            <a class="instagram-follow-btn" href="<?php echo esc_url($profile_url); ?>" target="_blank" rel="noopener noreferrer">Seguir</a>
        </div>
    <?php elseif ($show_header): ?>
        <!-- Header del perfil (clásico) -->
        <div class="instagram-feed-header">
            <div class="instagram-profile-info">
                <h2 class="instagram-profile-name">
                    <a href="<?php echo esc_url($profile_url); ?>" target="_blank" rel="noopener noreferrer">
                        <?php echo esc_html($profile['username']); ?>
                    </a>
                </h2>
                <p class="instagram-profile-username">
                    <a href="<?php echo esc_url($profile_url); ?>" target="_blank" rel="noopener noreferrer">
                        @<?php echo esc_html($profile['username']); ?>
                    </a>
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Grid de posts -->
    <div class="instagram-feed-grid">
        <?php if ($display_mode === 'carousel'): ?>
            <div class="instagram-carousel-track">
        <?php endif; ?>

        <?php foreach ($items as $post):
            $media_url = Instagram_Feed_Helpers::get_media_url($post);
            $media_type = $post['media_type'];
            $caption_text = $post['caption'] ?? 'Instagram post';
            $is_clone = !empty($post['_clone']);
            ?>
            <a href="<?php echo esc_url($post['permalink']); ?>" target="_blank" rel="noopener noreferrer"
                class="instagram-post<?php echo $is_clone ? ' instagram-post-clone' : ''; ?>" aria-label="Ver en Instagram"
                <?php echo $is_clone ? 'aria-hidden="true" tabindex="-1"' : ''; ?>>

                <img src="<?php echo esc_url($media_url); ?>" srcset="<?php echo esc_url(str_replace('/s640x640/', '/s320x320/', $media_url)); ?> 320w,
                            <?php echo esc_url($media_url); ?> 640w"
                    sizes="(max-width: 480px) 100vw, (max-width: 768px) 50vw, 33vw"
                    alt="<?php echo esc_attr(Instagram_Feed_Helpers::truncate_text($caption_text, 100)); ?>" loading="lazy"
                    width="640" height="640" decoding="async" />

                <?php if ($style === 'modern'): ?>
                    <?php if (isset($icon_svg[$media_type])): ?>
                        <span class="instagram-media-icon"><?php echo $icon_svg[$media_type]; ?></span>
                    <?php endif; ?>
                    <div class="instagram-post-overlay">
                        <span class="instagram-overlay-icon"><?php echo $icon_svg['instagram']; ?></span>
                        <?php if (!empty($post['caption'])): ?>
                            <span class="instagram-post-caption"><?php echo esc_html(Instagram_Feed_Helpers::truncate_text($post['caption'], 90)); ?></span>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?php if ($media_type === 'VIDEO'): ?>
                        <span class="instagram-media-icon">▶ Video</span>
                    <?php elseif ($media_type === 'CAROUSEL_ALBUM'): ?>
                        <span class="instagram-media-icon">⊞ Álbum</span>
                    <?php endif; ?>
                    <div class="instagram-post-overlay"></div>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <?php if ($display_mode === 'carousel'): ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($style === 'modern' && $show_more_button): ?>
        <div class="instagram-feed-footer">
            <a class="instagram-more-btn" href="<?php echo esc_url($profile_url); ?>" target="_blank" rel="noopener noreferrer">
                <?php echo $icon_svg['instagram']; ?> Ver más en Instagram
            </a>
        </div>
    <?php endif; ?>
</div>
