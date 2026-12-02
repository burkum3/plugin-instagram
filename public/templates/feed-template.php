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

// URL del perfil de Instagram desde la API
$profile_url = isset($profile['link']) ? $profile['link'] : 'https://www.instagram.com/' . $profile['username'] . '/';

// Convertir hex a RGB para el overlay con opacidad
$rgb = Instagram_Feed_Helpers::hex_to_rgb($overlay_color);
$overlay_rgba = 'rgba(' . $rgb[0] . ',' . $rgb[1] . ',' . $rgb[2] . ',' . $overlay_opacity . ')';
?>

<style>
    .instagram-post {
        border-radius:
            <?php echo intval($border_radius); ?>
            px
    }

    .instagram-post-overlay {
        background-color:
            <?php echo $overlay_rgba; ?>
    }

    .instagram-feed-header {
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
    .instagram-profile-username a {
        color:
            <?php echo esc_attr($text_color); ?>
    }
</style>

<div class="instagram-feed-container instagram-feed-<?php echo esc_attr($display_mode); ?>">
    <?php if ($show_header): ?>
        <!-- Header del perfil -->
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
            <!-- Wrapper para animación infinita del carrusel -->
            <div class="instagram-carousel-track">
                <?php
                // Duplicar posts para efecto infinito
                $carousel_posts = array_merge($posts, $posts);
                foreach ($carousel_posts as $post):
                    ?>
                    <a href="<?php echo esc_url($post['permalink']); ?>" target="_blank" rel="noopener noreferrer"
                        class="instagram-post" aria-label="Ver en Instagram">
                        <?php
                        $media_url = Instagram_Feed_Helpers::get_media_url($post);
                        $media_type = $post['media_type'];
                        $caption_text = $post['caption'] ?? 'Instagram post';
                        ?>

                        <img src="<?php echo esc_url($media_url); ?>" srcset="<?php echo esc_url(str_replace('/s640x640/', '/s320x320/', $media_url)); ?> 320w,
                                    <?php echo esc_url($media_url); ?> 640w"
                            sizes="(max-width: 480px) 100vw, (max-width: 768px) 50vw, 33vw"
                            alt="<?php echo esc_attr(Instagram_Feed_Helpers::truncate_text($caption_text, 100)); ?>"
                            loading="lazy" width="640" height="640" decoding="async" />

                        <?php if ($media_type === 'VIDEO'): ?>
                            <span class="instagram-media-icon">▶ Video</span>
                        <?php elseif ($media_type === 'CAROUSEL_ALBUM'): ?>
                            <span class="instagram-media-icon">⊞ Álbum</span>
                        <?php endif; ?>

                        <div class="instagram-post-overlay"></div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <!-- Grid normal -->
            <?php foreach ($posts as $post): ?>
                <a href="<?php echo esc_url($post['permalink']); ?>" target="_blank" rel="noopener noreferrer"
                    class="instagram-post" aria-label="Ver en Instagram">
                    <?php
                    $media_url = Instagram_Feed_Helpers::get_media_url($post);
                    $media_type = $post['media_type'];
                    $caption_text = $post['caption'] ?? 'Instagram post';
                    ?>

                    <img src="<?php echo esc_url($media_url); ?>" srcset="<?php echo esc_url(str_replace('/s640x640/', '/s320x320/', $media_url)); ?> 320w,
                                <?php echo esc_url($media_url); ?> 640w"
                        sizes="(max-width: 480px) 100vw, (max-width: 768px) 50vw, 33vw"
                        alt="<?php echo esc_attr(Instagram_Feed_Helpers::truncate_text($caption_text, 100)); ?>" loading="lazy"
                        width="640" height="640" decoding="async" />

                    <?php if ($media_type === 'VIDEO'): ?>
                        <span class="instagram-media-icon">▶ Video</span>
                    <?php elseif ($media_type === 'CAROUSEL_ALBUM'): ?>
                        <span class="instagram-media-icon">⊞ Álbum</span>
                    <?php endif; ?>

                    <div class="instagram-post-overlay"></div>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>