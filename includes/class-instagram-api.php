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
     * Máximo de posts que se piden y guardan en caché; cada feed muestra los que necesita
     */
    const MAX_POSTS = 24;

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

        // Campos extra para la cabecera moderna; si la cuenta no los admite, se repite con los básicos
        $basic_fields = 'id,username,account_type,media_count';
        foreach (array($basic_fields . ',name,profile_picture_url,followers_count', $basic_fields) as $fields) {
            $url = $this->api_base_url . 'me?fields=' . $fields . '&access_token=' . $this->access_token;

            $response = wp_remote_get($url, array(
                'timeout' => 15,
            ));

            if (is_wp_error($response)) {
                return $response;
            }

            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (!isset($data['error']) || 190 === (int) ($data['error']['code'] ?? 0)) {
                break;
            }
        }

        // Verificar si hay error en la respuesta
        if (isset($data['error'])) {
            self::flag_if_token_error($data);
            return new WP_Error(
                'api_error',
                $data['error']['message'] ?? 'Error al conectar con Instagram'
            );
        }

        // Respuesta sin datos (p. ej. una página de error): no guardarla en caché
        if (empty($data['username'])) {
            return new WP_Error('api_error', 'Respuesta no válida de Instagram');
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

        $limit = max(1, min(self::MAX_POSTS, (int) $limit));

        // Intentar obtener desde caché
        $cached_posts = get_transient('instagram_feed_posts');
        if (false !== $cached_posts) {
            return array_slice($cached_posts, 0, $limit);
        }

        // Construir URL
        $fields = 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp';
        $url = $this->api_base_url . 'me/media?fields=' . $fields . '&limit=' . self::MAX_POSTS . '&access_token=' . $this->access_token;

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
            self::flag_if_token_error($data);
            return new WP_Error(
                'api_error',
                $data['error']['message'] ?? 'Error al obtener posts de Instagram'
            );
        }

        if (!isset($data['data'])) {
            return new WP_Error('api_error', 'Respuesta no válida de Instagram');
        }

        // Guardar en caché por 2 horas (optimizado para reducir llamadas API)
        set_transient('instagram_feed_posts', $data['data'], 2 * HOUR_IN_SECONDS);
        return array_slice($data['data'], 0, $limit);
    }

    /**
     * Perfil y posts para la web. Si Instagram falla (token revocado, sin conexión...), devuelve
     * los últimos que se obtuvieron; WP_Error solo si nunca se obtuvo ninguno.
     */
    public function get_feed($limit)
    {
        $backup = get_option('instagram_feed_backup');
        $feed = $backup;

        // Tras un fallo se esperan 15 minutos, para no retrasar cada visita con otra llamada fallida
        if (!$backup || !get_transient('instagram_feed_retry')) {
            $profile = $this->get_profile_info();
            $posts = is_wp_error($profile) ? $profile : $this->get_recent_posts(self::MAX_POSTS);

            if (!is_wp_error($posts)) {
                $feed = array('profile' => $profile, 'posts' => $posts);
                update_option('instagram_feed_backup', $feed, false);
            } elseif ($backup) {
                set_transient('instagram_feed_retry', 1, 15 * MINUTE_IN_SECONDS);
            } else {
                return $posts;
            }
        }

        $feed['posts'] = array_slice($feed['posts'], 0, max(1, min(self::MAX_POSTS, (int) $limit)));
        return $feed;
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
     * Renovar el token de larga duración (60 días más). Instagram solo lo permite
     * si el token tiene al menos 24 h y no ha caducado.
     */
    public function refresh_token()
    {
        $url = $this->api_base_url . 'refresh_access_token?grant_type=ig_refresh_token&access_token=' . rawurlencode($this->access_token);
        $response = wp_remote_get($url, array('timeout' => 15));
        if (is_wp_error($response)) {
            return $response;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($data['access_token'])) {
            return new WP_Error('api_error', $data['error']['message'] ?? 'No se pudo renovar el token de Instagram');
        }

        return $data;
    }

    /**
     * Comprobar el token contra la API, sin caché. Error 'api_error' = Instagram lo rechaza;
     * cualquier otro error es de red y no dice nada del token.
     */
    public function check_token()
    {
        $response = wp_remote_get($this->api_base_url . 'me?fields=id&access_token=' . rawurlencode($this->access_token), array('timeout' => 15));
        if (is_wp_error($response)) {
            return $response;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (isset($data['error'])) {
            return new WP_Error('api_error', $data['error']['message'] ?? 'Token no válido');
        }

        return true;
    }

    /**
     * Tarea diaria (WP-Cron): renueva el token y avisa si no funciona o va a caducar.
     */
    public static function daily_check()
    {
        $api = new self();
        if (empty($api->access_token)) {
            return;
        }

        update_option('instagram_feed_last_check', time());

        $refreshed = $api->refresh_token();
        if (!is_wp_error($refreshed)) {
            update_option('instagram_feed_token', $refreshed['access_token']);
            update_option('instagram_feed_token_expires', time() + (int) ($refreshed['expires_in'] ?? 0));
            update_option('instagram_feed_token_refreshed', time());
            self::set_token_error('');
            return;
        }

        // No se pudo renovar (p. ej. token de menos de 24 h): ver si al menos sigue valiendo
        $check = $api->check_token();
        if (is_wp_error($check)) {
            if ('api_error' === $check->get_error_code()) {
                self::set_token_error($check->get_error_message());
            }
            return;
        }

        $expires = (int) get_option('instagram_feed_token_expires', 0);
        if ($expires && $expires < time() + 7 * DAY_IN_SECONDS) {
            self::set_token_error(sprintf(
                'El token caduca el %s y no se ha podido renovar automáticamente (%s).',
                date_i18n(get_option('date_format'), $expires),
                $refreshed->get_error_message()
            ));
        }
    }

    /**
     * Código 190 = token caducado, revocado o no válido
     */
    private static function flag_if_token_error($data)
    {
        if (isset($data['error']['code']) && 190 === (int) $data['error']['code']) {
            self::set_token_error($data['error']['message'] ?? 'Token no válido');
        }
    }

    /**
     * Guardar (o borrar con '') el problema del token; manda un email solo cuando el problema es nuevo.
     */
    public static function set_token_error($message)
    {
        $previous = get_option('instagram_feed_token_error', '');
        if ($message === $previous) {
            return;
        }

        update_option('instagram_feed_token_error', $message);
        if ('' === $message) {
            return;
        }

        wp_mail(
            get_option('admin_email'),
            sprintf('[%s] El token de Instagram necesita atención', get_bloginfo('name')),
            "El feed de Instagram de " . home_url() . " tiene un problema con el token:\n\n"
                . $message . "\n\n"
                . "Genera un token nuevo y pégalo aquí:\n" . admin_url('admin.php?page=instagram-feed') . "\n"
        );
    }

    /**
     * Al guardar un token nuevo, olvidar el problema y la caducidad del anterior
     */
    public static function token_changed()
    {
        delete_option('instagram_feed_token_expires');
        delete_option('instagram_feed_token_refreshed');
        update_option('instagram_feed_token_error', '');
    }

    /**
     * Limpiar caché
     */
    public static function clear_cache()
    {
        delete_transient('instagram_feed_profile');
        delete_transient('instagram_feed_posts');
        delete_transient('instagram_feed_retry');
    }
}
