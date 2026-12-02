<?php
/**
 * Clase para manejar las llamadas a la API de Instagram
 */

if (!defined('ABSPATH')) {
    exit;
}

class Instagram_Feed_API
{

    /**
     * URL base de la API de Instagram Graph
     */
    private $api_base_url = 'https://graph.instagram.com/';

    /**
     * Token de acceso
     */
    private $access_token;

    /**
     * Constructor
     */
    public function __construct($access_token = null)
    {
        $this->access_token = $access_token ?: get_option('instagram_feed_token');
    }

    /**
     * Obtener información del perfil
     */
    public function get_profile_info()
    {
        // Verificar si hay token
        if (empty($this->access_token)) {
            return new WP_Error('no_token', 'No se ha configurado el token de Instagram');
        }

        // Intentar obtener desde caché
        $cached_profile = get_transient('instagram_feed_profile');
        if (false !== $cached_profile) {
            return $cached_profile;
        }

        // Construir URL
        $url = $this->api_base_url . 'me?fields=id,username,account_type,media_count&access_token=' . $this->access_token;

        // Hacer petición
        $response = wp_remote_get($url, array(
            'timeout' => 15,
        ));

        // Verificar errores
        if (is_wp_error($response)) {
            return $response;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        // Verificar si hay error en la respuesta
        if (isset($data['error'])) {
            return new WP_Error(
                'api_error',
                $data['error']['message'] ?? 'Error al conectar con Instagram'
            );
        }

        // Guardar en caché por 6 horas (el perfil cambia raramente)
        set_transient('instagram_feed_profile', $data, 6 * HOUR_IN_SECONDS);

        return $data;
    }

    /**
     * Obtener los últimos posts
     */
    public function get_recent_posts($limit = 9)
    {
        // Verificar si hay token
        if (empty($this->access_token)) {
            return new WP_Error('no_token', 'No se ha configurado el token de Instagram');
        }

        // Intentar obtener desde caché
        $cached_posts = get_transient('instagram_feed_posts');
        if (false !== $cached_posts) {
            return $cached_posts;
        }

        // Construir URL
        $fields = 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp';
        $url = $this->api_base_url . 'me/media?fields=' . $fields . '&limit=' . $limit . '&access_token=' . $this->access_token;

        // Hacer petición
        $response = wp_remote_get($url, array(
            'timeout' => 15,
        ));

        // Verificar errores
        if (is_wp_error($response)) {
            return $response;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        // Verificar si hay error en la respuesta
        if (isset($data['error'])) {
            return new WP_Error(
                'api_error',
                $data['error']['message'] ?? 'Error al obtener posts de Instagram'
            );
        }

        // Guardar en caché por 2 horas (optimizado para reducir llamadas API)
        if (isset($data['data'])) {
            set_transient('instagram_feed_posts', $data['data'], 2 * HOUR_IN_SECONDS);
            return $data['data'];
        }

        return array();
    }

    /**
     * Validar token
     */
    public function validate_token()
    {
        $profile = $this->get_profile_info();

        if (is_wp_error($profile)) {
            return false;
        }

        return isset($profile['id']);
    }

    /**
     * Limpiar caché
     */
    public static function clear_cache()
    {
        delete_transient('instagram_feed_profile');
        delete_transient('instagram_feed_posts');
    }
}
