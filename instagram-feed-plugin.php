<?php
/**
 * Plugin Name: Instagram Feed - MDP
 * Description: Muestra un feed de Instagram con los 9 últimos posts usando la API de Instagram Graph
 * Version: 1.4.1
 * Author: MDP Marketing Digital Pymes
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: instagram-feed
 */

// Si se accede directamente, salir
if (!defined('ABSPATH')) {
    exit;
}

// Definir constantes del plugin
define('INSTAGRAM_FEED_VERSION', '1.4.1');
define('INSTAGRAM_FEED_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('INSTAGRAM_FEED_PLUGIN_URL', plugin_dir_url(__FILE__));
// Web con el panel MDP Licencias. El feed solo se muestra en las webs aprobadas allí
if (!defined('INSTAGRAM_FEED_LICENSE_URL')) {
    define('INSTAGRAM_FEED_LICENSE_URL', 'https://control.pramos.es');
}

// Actualizaciones automáticas desde las releases del repo público de GitHub (asset plugin-instagram.zip)
require INSTAGRAM_FEED_PLUGIN_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';
$instagram_feed_updater = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker('https://github.com/burkum3/plugin-instagram/', __FILE__, 'plugin-instagram');
// Solo el zip de la release es un paquete válido (el zipball del repo incluye tools/)
$instagram_feed_updater->getVcsApi()->enableReleaseAssets('/plugin-instagram\.zip($|[?&#])/i', YahnisElsts\PluginUpdateChecker\v5p7\Vcs\Api::REQUIRE_RELEASE_ASSETS);

/**
 * Clase principal del plugin
 */
class Instagram_Feed_Plugin {
    
    /**
     * Instancia única del plugin
     */
    private static $instance = null;

    /**
     * Cliente de licencias, o null si no hay panel configurado
     */
    private $license = null;
    
    /**
     * Obtener instancia única
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }
    
    /**
     * Cargar dependencias
     */
    private function load_dependencies() {
        require_once INSTAGRAM_FEED_PLUGIN_DIR . 'includes/class-instagram-api.php';
        require_once INSTAGRAM_FEED_PLUGIN_DIR . 'includes/class-instagram-helpers.php';
        require_once INSTAGRAM_FEED_PLUGIN_DIR . 'admin/class-instagram-admin.php';
        require_once INSTAGRAM_FEED_PLUGIN_DIR . 'public/class-instagram-public.php';

        if (INSTAGRAM_FEED_LICENSE_URL) {
            require_once INSTAGRAM_FEED_PLUGIN_DIR . 'includes/class-mdp-license-client.php';
            $this->license = new MDP_License_Client(INSTAGRAM_FEED_LICENSE_URL, __FILE__, 'plugin-instagram');
        }
    }

    /**
     * ¿Puede mostrarse el feed en esta web?
     */
    public function is_licensed() {
        return !$this->license || $this->license->is_active();
    }
    
    /**
     * Inicializar hooks
     */
    private function init_hooks() {
        // Activación del plugin
        register_activation_hook(__FILE__, array($this, 'activate'));
        
        // Desactivación del plugin
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));

        // Renovación diaria del token. Se programa en init porque las actualizaciones no ejecutan la activación
        add_action('instagram_feed_daily_check', array('Instagram_Feed_API', 'daily_check'));
        add_action('init', function () {
            if (!wp_next_scheduled('instagram_feed_daily_check')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'instagram_feed_daily_check');
            }
        });
        add_action('update_option_instagram_feed_token', array('Instagram_Feed_API', 'token_changed'));

        // Inicializar admin
        if (is_admin()) {
            Instagram_Feed_Admin::get_instance();
        }
        
        // Inicializar frontend
        Instagram_Feed_Public::get_instance();
    }
    
    /**
     * Activación del plugin
     */
    public function activate() {
        // Crear opciones por defecto
        if (!get_option('instagram_feed_token')) {
            add_option('instagram_feed_token', '');
        }
        
        // Limpiar caché
        delete_transient('instagram_feed_profile');
        delete_transient('instagram_feed_posts');
    }
    
    /**
     * Desactivación del plugin
     */
    public function deactivate() {
        wp_clear_scheduled_hook('instagram_feed_daily_check');

        // Limpiar transients
        delete_transient('instagram_feed_profile');
        delete_transient('instagram_feed_posts');
    }
}

/**
 * Iniciar el plugin
 */
function instagram_feed_init() {
    return Instagram_Feed_Plugin::get_instance();
}

// Iniciar el plugin
instagram_feed_init();
