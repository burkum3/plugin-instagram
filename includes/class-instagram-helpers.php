<?php
/**
 * Funciones auxiliares para el plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class Instagram_Feed_Helpers
{

    /**
     * Formatear fecha relativa
     */
    public static function time_ago($timestamp)
    {
        $time = strtotime($timestamp);
        $time_diff = time() - $time;

        if ($time_diff < 60) {
            return 'Hace un momento';
        } elseif ($time_diff < 3600) {
            $minutes = floor($time_diff / 60);
            return sprintf(_n('Hace %d minuto', 'Hace %d minutos', $minutes, 'instagram-feed'), $minutes);
        } elseif ($time_diff < 86400) {
            $hours = floor($time_diff / 3600);
            return sprintf(_n('Hace %d hora', 'Hace %d horas', $hours, 'instagram-feed'), $hours);
        } elseif ($time_diff < 604800) {
            $days = floor($time_diff / 86400);
            return sprintf(_n('Hace %d día', 'Hace %d días', $days, 'instagram-feed'), $days);
        } else {
            return date_i18n('j M Y', $time);
        }
    }

    /**
     * Obtener URL de imagen según tipo de media (optimizada para rendimiento)
     */
    public static function get_media_url($post)
    {
        $url = '';

        if ($post['media_type'] === 'VIDEO') {
            $url = isset($post['thumbnail_url']) ? $post['thumbnail_url'] : $post['media_url'];
        } else {
            $url = $post['media_url'];
        }

        // Optimizar URL de Instagram para obtener versión más pequeña
        // Instagram CDN usa diferentes tamaños: s150x150, s320x320, s640x640, etc.
        // Usamos 640x640 como tamaño óptimo (buena calidad, peso reducido)
        if (strpos($url, 'cdninstagram') !== false || strpos($url, 'fbcdn') !== false) {
            // Reemplazar con versión de 640x640
            $url = preg_replace('/\/s\d+x\d+\//', '/s640x640/', $url);
            // Reemplazar patrón /e35/ que usa Instagram
            $url = preg_replace('/\/e35\//', '/s640x640/', $url);
        }

        return $url;
    }

    /**
     * Convertir color hex a array RGB
     */
    public static function hex_to_rgb($hex)
    {
        $hex = ltrim($hex, '#');
        return array(
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2))
        );
    }

    /**
     * Sanitizar token
     */
    public static function sanitize_token($token)
    {
        return sanitize_text_field(trim($token));
    }

    /**
     * Truncar texto
     */
    public static function truncate_text($text, $length = 100)
    {
        // mb_: con strlen/substr se partían tildes y esc_attr() vaciaba el texto
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $length)) . '…';
    }
}
