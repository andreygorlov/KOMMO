<?php
/**
 * Plugin Name: Kommo Senzey Search
 * Plugin URI: https://example.com
 * Description: תוסף לחיפוש לקוחות ב-Senzey לפי מספר טלפון
 * Version: 2.3.0
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Author: Your Name
 * Author URI: https://example.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kommo-senzey-search
 * Domain Path: /languages
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('KOMMO_SENZEY_VERSION', '2.3.0');
define('KOMMO_SENZEY_PLUGIN_URL', plugin_dir_url(__FILE__));

class Kommo_Senzey_Search {
    
    private static $instance = null;
    
    const PIPELINE_FIELD_ID = 2094550;
    const CLIENT_TYPE_FIELD_ID = 2083806;
    const PIPELINE_FIELD_NAMES = array(
        '1374938' => 'הנהלת חשבונות',
        '1374940' => 'גרפיקה',
        '1374942' => 'שירות לקוחות',
    );
    const KOMMO_PIPELINES_TRANSIENT = 'kommo_pipelines';
    const KOMMO_PIPELINES_TTL = 3600;
    
    // טוקן מובנה בקוד - אם לא מוגדר ב-options, ישתמש בזה
    // ⚠️ אזהרה: הטוקן הזה נחתך! הוא מסתיים ב-"ZXAiOjE5MjYzNz" אבל חסר החלק השלישי של ה-JWT
    // יש להחליף אותו בטוקן המלא מ-KOMMO (אמור להיות 500+ תווים עם 3 חלקים מופרדים בנקודות)
    const KOMMO_TOKEN_DEFAULT = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiIsImp0aSI6ImU0OWEyZDJlZTA3MzdlNWU0N2MxYmRjMGJhMTJmMTBiOGY5NThkNDhkNzQ0NWY1MzcyZTQyOGFjNDRkODFhMDY0Y2FiMTgwNThjMjI5ZDFkIn0.eyJhdWQiOiI3ZjQxYzM3Ny1hN2I1LTQ1ZmEtYWI4Yi1jNzQ0YWI0YmNkNWUiLCJqdGkiOiJlNDlhMmQyZWUwNzM3ZTVlNDdjMWJkYzBiYTEyZjEwYjhmOTU4ZDQ4ZDc0NDVmNTM3MmU0MjhhYzQ0ZDgxYTA2NGNhYjE4MDU4YzIyOWQxZCIsImlhdCI6MTc2ODY2OTg3NCwibmJmIjoxNzY4NjY5ODc0LCJleHAiOjE5MjYzNz';
    const KOMMO_SUBDOMAIN_DEFAULT = 'plusdesign24';
    const KOMMO_SECRET_KEY_DEFAULT = 'L9QtR3B5WuNNmQTLoCPtY1XMcSbI1qruty0iLoXfslYzVkRAal3H51tuABv49dKX';
    const KOMMO_INTEGRATION_ID_DEFAULT = '6e168781-5fc4-4a10-9c20-9cc7046f1ab6';
    
    // פונקציה עזר לקבלת הטוקן - קודם מ-wp-config.php, אחרת מ-options, אחרת מהקבוע
    private function get_kommo_token() {
        // קודם נבדוק אם הטוקן מוגדר ב-wp-config.php (הכי יציב)
        if (defined('KOMMO_TOKEN')) {
            $token = KOMMO_TOKEN;
        } else {
            $token = get_option('kommo_token', '');
            if (empty($token)) {
                $token = self::KOMMO_TOKEN_DEFAULT;
            }
        }
        
        // ניקוי הטוקן - הסרת רווחים בלבד
        // חשוב: לא נסיר תווים כמו +, /, = כי הם חלק מ-JWT Base64 encoding
        // JWT token תקין מכיל: אותיות, מספרים, נקודות (.), מקפים (-), קו תחתון (_), פלוס (+), סלאש (/), שווה (=)
        $token = trim($token);
        $token = preg_replace('/\s+/', '', $token); // הסרת כל הרווחים בלבד
        // לא נסיר תווים אחרים כי הם חלק מה-JWT!
        
        // בדיקה שהטוקן לא נחתך - JWT אמור להיות 3 חלקים מופרדים בנקודות
        $token_parts = explode('.', $token);
        if (count($token_parts) < 3) {
            // הטוקן נחתך - נסה לקבל אותו שוב מהמקור
            if (defined('KOMMO_TOKEN')) {
                $raw_token = KOMMO_TOKEN;
            } else {
                $raw_token = get_option('kommo_token', '');
                if (empty($raw_token)) {
                    $raw_token = self::KOMMO_TOKEN_DEFAULT;
                }
            }
            
            if (!empty($raw_token) && strlen($raw_token) > strlen($token)) {
                $token = trim($raw_token);
                $token = preg_replace('/\s+/', '', $token);
            }
            
            // לוג אם הטוקן עדיין נחתך
            if (WP_DEBUG && function_exists('error_log')) {
                $parts_check = explode('.', $token);
                if (count($parts_check) < 3) {
                    error_log('KOMMO Plugin: Token is truncated! Parts: ' . count($parts_check) . ', Length: ' . strlen($token) . ', Source: ' . (defined('KOMMO_TOKEN') ? 'wp-config.php' : 'options'));
                }
            }
        }
        
        return $token;
    }
    
    private function get_kommo_subdomain() {
        // קודם נבדוק אם מוגדר ב-wp-config.php
        if (defined('KOMMO_SUBDOMAIN')) {
            return KOMMO_SUBDOMAIN;
        }
        $subdomain = get_option('kommo_subdomain', '');
        if (empty($subdomain)) {
            return self::KOMMO_SUBDOMAIN_DEFAULT;
        }
        return $subdomain;
    }
    
    private function get_kommo_secret_key() {
        // קודם נבדוק אם מוגדר ב-wp-config.php
        if (defined('KOMMO_SECRET_KEY')) {
            return KOMMO_SECRET_KEY;
        }
        $key = get_option('kommo_secret_key', '');
        if (empty($key)) {
            return self::KOMMO_SECRET_KEY_DEFAULT;
        }
        return $key;
    }
    
    private function get_kommo_integration_id() {
        // קודם נבדוק אם מוגדר ב-wp-config.php
        if (defined('KOMMO_INTEGRATION_ID')) {
            return KOMMO_INTEGRATION_ID;
        }
        $id = get_option('kommo_integration_id', '');
        if (empty($id)) {
            return self::KOMMO_INTEGRATION_ID_DEFAULT;
        }
        return $id;
    }
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('init', array($this, 'init'));
        add_action('wp_ajax_kommo_search', array($this, 'ajax_search_kommo'));
        add_action('wp_ajax_nopriv_kommo_search', array($this, 'ajax_search_kommo'));
        add_action('wp_ajax_kommo_add_lead', array($this, 'ajax_add_lead'));
        add_action('wp_ajax_nopriv_kommo_add_lead', array($this, 'ajax_add_lead'));
        add_action('wp_ajax_kommo_get_contact_full', array($this, 'ajax_get_contact_full'));
        add_action('wp_ajax_nopriv_kommo_get_contact_full', array($this, 'ajax_get_contact_full'));
        add_action('wp_ajax_kommo_get_leads', array($this, 'ajax_get_leads'));
        add_action('wp_ajax_nopriv_kommo_get_leads', array($this, 'ajax_get_leads'));
        add_action('wp_ajax_kommo_get_lead_details', array($this, 'ajax_get_lead_details'));
        add_action('wp_ajax_nopriv_kommo_get_lead_details', array($this, 'ajax_get_lead_details'));
        add_action('wp_ajax_kommo_get_pipelines', array($this, 'ajax_get_pipelines'));
        add_action('wp_ajax_nopriv_kommo_get_pipelines', array($this, 'ajax_get_pipelines'));
        add_action('wp_ajax_kommo_get_statuses', array($this, 'ajax_get_statuses'));
        add_action('wp_ajax_nopriv_kommo_get_statuses', array($this, 'ajax_get_statuses'));
        add_action('wp_ajax_kommo_get_client_types', array($this, 'ajax_get_client_types'));
        add_action('wp_ajax_nopriv_kommo_get_client_types', array($this, 'ajax_get_client_types'));
        add_action('wp_ajax_kommo_update_lead', array($this, 'ajax_update_lead'));
        add_action('wp_ajax_nopriv_kommo_update_lead', array($this, 'ajax_update_lead'));
        add_action('wp_ajax_kommo_add_lead_note', array($this, 'ajax_add_lead_note'));
        add_action('wp_ajax_nopriv_kommo_add_lead_note', array($this, 'ajax_add_lead_note'));
        add_action('wp_ajax_kommo_test_connection', array($this, 'ajax_test_connection'));
        add_shortcode('kommo_senzey_search', array($this, 'render_search_form'));
        add_shortcode('kommo_add_lead', array($this, 'render_kommo_add_form'));
        
        // Admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
    }
    
    public function init() {
        // Load text domain for translations
        load_plugin_textdomain('kommo-senzey-search', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }
    
    private function load_scripts() {
        // Enqueue CSS
        wp_enqueue_style(
            'kommo-senzey-search-style',
            KOMMO_SENZEY_PLUGIN_URL . 'assets/css/style.css',
            array(),
            KOMMO_SENZEY_VERSION
        );
        
        // Enqueue JavaScript
        wp_enqueue_script(
            'kommo-senzey-search-script',
            KOMMO_SENZEY_PLUGIN_URL . 'assets/js/script.js',
            array('jquery'),
            KOMMO_SENZEY_VERSION,
            true
        );
        
        // Localize script for AJAX
        $kommo_subdomain = $this->get_kommo_subdomain();
        
        wp_localize_script('kommo-senzey-search-script', 'kommoSenzeyAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('kommo_senzey_search_nonce'),
            'kommo_nonce' => wp_create_nonce('kommo_search_nonce'),
            'kommo_subdomain' => $kommo_subdomain,
            'pipeline_field_id' => 2094550,
            'client_type_field_id' => 2083806,
            'pipeline_field_names' => array(
                '1374938' => 'הנהלת חשבונות',
                '1374940' => 'גרפיקה',
                '1374942' => 'שירות לקוחות'
            )
        ));
    }
    
    public function render_search_form($atts) {
        // Load scripts when shortcode is rendered
        $this->load_scripts();
        
        $atts = shortcode_atts(array(
            'title' => ''
        ), $atts);
        
        ob_start();
        ?>
        <div class="kommo-senzey-search-container">
            <button type="button" class="kommo-settings-btn" id="kommo-settings-btn" title="הגדרות" aria-label="הגדרות">⚙️</button>
            <?php if ( ! empty( $atts['title'] ) ) : ?><h1 class="kommo-senzey-search-title"><?php echo esc_html( $atts['title'] ); ?></h1><?php endif; ?>
            
            <!-- Settings popup -->
            <div class="kommo-settings-overlay" id="kommo-settings-overlay" style="display: none;"></div>
            <div class="kommo-settings-popup" id="kommo-settings-popup" style="display: none;">
                <div class="kommo-settings-header">
                    <h3>הגדרות</h3>
                    <button type="button" class="kommo-settings-close" id="kommo-settings-close" aria-label="סגור">×</button>
                </div>
                <div class="kommo-settings-body">
                    <div class="kommo-settings-group">
                        <label>באיזה פייפלינים לחפש:</label>
                        <div class="kommo-settings-pipelines">
                            <label class="kommo-settings-check"><input type="checkbox" name="kommo-set-pipeline" value="1374942"> שירות לקוחות</label>
                            <label class="kommo-settings-check"><input type="checkbox" name="kommo-set-pipeline" value="1374940"> גרפיקה</label>
                            <label class="kommo-settings-check"><input type="checkbox" name="kommo-set-pipeline" value="1374938"> הנהלת חשבונות</label>
                        </div>
                    </div>
                    <div class="kommo-settings-group">
                        <label for="kommo-set-default-status">ברירת מחדל נציג:</label>
                        <select id="kommo-set-default-status" class="kommo-senzey-phone-input">
                            <option value="">— ללא ברירת מחדל —</option>
                        </select>
                    </div>
                </div>
                <div class="kommo-settings-footer">
                    <button type="button" class="kommo-settings-save kommo-senzey-search-btn" id="kommo-settings-save">שמור</button>
                    <button type="button" class="kommo-settings-cancel" id="kommo-settings-cancel">ביטול</button>
                </div>
            </div>
            
            <!-- שלב 1: חיפוש -->
            <div id="kommo-stage-search" class="kommo-stage">
                <div class="kommo-senzey-search-form">
                    <div class="kommo-senzey-form-group kommo-phone-input-wrapper">
                        <label for="kommo-unified-phone">מספר טלפון:</label>
                        <input 
                            type="tel" 
                            id="kommo-unified-phone" 
                            class="kommo-senzey-phone-input"
                            placeholder="0501234567 או 972515608873 (רק ספרות, 10–12 תווים)"
                            autocomplete="tel"
                            inputmode="numeric"
                            maxlength="12"
                            pattern="[0-9]*"
                        >
                        <div id="kommo-search-history" class="kommo-search-history-dropdown"></div>
                    </div>
                    <div class="kommo-senzey-form-group">
                        <label for="kommo-unified-note">הערה:</label>
                        <textarea id="kommo-unified-note" class="kommo-senzey-phone-input" rows="3" placeholder="הערה שתתווסף לליד (ניתן לרשום כבר עכשיו)"></textarea>
                    </div>
                    <button class="kommo-senzey-search-btn" id="kommo-unified-search-btn">
                        🔍 חפש ב-Kommo
                    </button>
                </div>
                <div id="kommo-unified-message"></div>
            </div>

            <!-- שלב 2: תוצאות -->
            <div id="kommo-stage-results" class="kommo-stage" style="display: none;">
                <div id="kommo-unified-results" class="kommo-senzey-results"></div>
                <div class="kommo-stage-actions" style="margin-top: 20px;">
                    <button type="button" class="kommo-senzey-search-btn kommo-restart-btn" id="kommo-restart-btn" style="background: #6c757d;">
                        🔄 התחל מחדש
                    </button>
                </div>
            </div>

            <!-- שלב 3: פעולה (הוספת ליד) -->
            <div id="kommo-stage-action" class="kommo-stage" style="display: none;">
                <div id="kommo-add-lead-form-container" style="padding: 20px; background: #f8f9fa; border-radius: 8px;">
                    <h3 id="kommo-add-lead-title" style="margin-bottom: 20px;">➕ הוספת ליד חדש ל-Kommo</h3>
                    <div class="kommo-senzey-search-form">
                        <div class="kommo-form-row">
                            <div class="kommo-senzey-form-group kommo-field-status">
                                <label for="kommo-add-status">נציג *:</label>
                                <select id="kommo-add-status" class="kommo-senzey-phone-input" required disabled>
                                    <option value="">בחר pipeline קודם</option>
                                </select>
                            </div>
                            <div class="kommo-senzey-form-group kommo-field-pipeline">
                                <label for="kommo-add-pipeline">וואטסאפ</label>
                                <select id="kommo-add-pipeline" class="kommo-senzey-phone-input" required>
                                    <option value="">טוען pipelines...</option>
                                </select>
                            </div>
                        </div>
                        <div class="kommo-form-row">
                            <div class="kommo-senzey-form-group kommo-field-name">
                                <label for="kommo-add-name">שם *:</label>
                                <input type="text" id="kommo-add-name" class="kommo-senzey-phone-input" required>
                            </div>
                            <div class="kommo-senzey-form-group kommo-field-client-type">
                                <label for="kommo-add-client-type">סוג לקוח *:</label>
                                <select id="kommo-add-client-type" class="kommo-senzey-phone-input" required>
                                    <option value="">טוען אפשרויות...</option>
                                </select>
                            </div>
                        </div>
                        <div class="kommo-senzey-form-group kommo-field-company" id="kommo-company-field" style="display: none;">
                            <label for="kommo-add-company">שם החברה:</label>
                            <input type="text" id="kommo-add-company" class="kommo-senzey-phone-input">
                        </div>
                        <div class="kommo-form-row">
                            <div class="kommo-senzey-form-group kommo-field-phone">
                                <label for="kommo-add-phone">מספר טלפון *:</label>
                                <input type="tel" id="kommo-add-phone" class="kommo-senzey-phone-input" required readonly>
                            </div>
                            <div class="kommo-senzey-form-group kommo-field-email">
                                <label for="kommo-add-email">אימייל:</label>
                                <input type="email" id="kommo-add-email" class="kommo-senzey-phone-input" autocomplete="email">
                                <span class="kommo-email-error" aria-live="polite"></span>
                            </div>
                        </div>
                        <div class="kommo-senzey-form-group kommo-field-note">
                            <label for="kommo-add-note">הערה:</label>
                            <textarea id="kommo-add-note" class="kommo-senzey-phone-input" rows="3" placeholder="הערה שתתווסף לליד"></textarea>
                        </div>
                        <input type="hidden" id="kommo-add-contact-id" value="">
                        <input type="hidden" id="kommo-add-company-id" value="">
                        <input type="hidden" id="kommo-add-pipeline-field-enum-id" value="">
                        <div class="kommo-form-buttons">
                            <button class="kommo-senzey-search-btn" id="kommo-add-btn">
                                הוסף ליד ל-Kommo
                            </button>
                            <button type="button" class="kommo-senzey-search-btn" id="kommo-cancel-add-btn" style="background: #6c757d;">
                                ← חזרה לתוצאות
                            </button>
                            <button type="button" class="kommo-senzey-search-btn kommo-restart-btn" id="kommo-restart-from-action" style="background: #6c757d;">
                                🔄 התחל מחדש
                            </button>
                        </div>
                    </div>
                    <div id="kommo-add-message"></div>
                </div>
            </div>

            <!-- שלב 4: אישור הערה לליד פעיל -->
            <div id="kommo-stage-confirm-note" class="kommo-stage" style="display: none;">
                <div id="kommo-confirm-note-form-container" style="padding: 20px; background: #f8f9fa; border-radius: 8px;">
                    <h3 id="kommo-confirm-note-title" style="margin-bottom: 20px;">📝 אישור הוספת הערה לליד</h3>
                    <div class="kommo-senzey-search-form">
                        <div class="kommo-senzey-form-group">
                            <p id="kommo-confirm-note-status-info" style="color: #666; margin-bottom: 15px; font-size: 14px;">*ליד פעיל - לא ניתן לשינוי נציג</p>
                        </div>
                        <div class="kommo-senzey-form-group">
                            <label for="kommo-confirm-note-edit">הערה:</label>
                            <textarea id="kommo-confirm-note-edit" class="kommo-senzey-phone-input" rows="4" placeholder="הערה שתתווסף לליד"></textarea>
                        </div>
                        <input type="hidden" id="kommo-confirm-note-lead-id" value="">
                        <div class="kommo-form-buttons">
                            <button class="kommo-senzey-search-btn" id="kommo-confirm-note-send-btn">
                                שלח ופתח ליד
                            </button>
                            <button type="button" class="kommo-senzey-search-btn" id="kommo-cancel-confirm-note-btn" style="background: #6c757d;">
                                ← חזרה לתוצאות
                            </button>
                            <button type="button" class="kommo-senzey-search-btn kommo-restart-btn" id="kommo-restart-from-confirm-note" style="background: #6c757d;">
                                🔄 התחל מחדש
                            </button>
                        </div>
                    </div>
                    <div id="kommo-confirm-note-message"></div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    // Render Kommo Add Lead Form (separate shortcode)
    public function render_kommo_add_form($atts) {
        // Load scripts when shortcode is rendered
        $this->load_scripts();
        
        $atts = shortcode_atts(array(
            'title' => 'הוספת ליד חדש ל-Kommo'
        ), $atts);
        
        ob_start();
        ?>
        <div class="kommo-senzey-search-container">
            <h1 class="kommo-senzey-search-title"><?php echo esc_html($atts['title']); ?></h1>
            
            <div class="kommo-senzey-search-form">
                <div class="kommo-form-row">
                    <div class="kommo-senzey-form-group">
                        <label for="kommo-add-status">נציג *:</label>
                        <select id="kommo-add-status" class="kommo-senzey-phone-input" required disabled>
                            <option value="">בחר pipeline קודם</option>
                        </select>
                    </div>
                    <div class="kommo-senzey-form-group">
                        <label for="kommo-add-pipeline">וואטסאפ</label>
                        <select id="kommo-add-pipeline" class="kommo-senzey-phone-input" required>
                            <option value="">טוען pipelines...</option>
                        </select>
                    </div>
                </div>
                <div class="kommo-form-row">
                    <div class="kommo-senzey-form-group">
                        <label for="kommo-add-name">שם *:</label>
                        <input type="text" id="kommo-add-name" class="kommo-senzey-phone-input" required>
                    </div>
                    <div class="kommo-senzey-form-group">
                        <label for="kommo-add-client-type">סוג לקוח *:</label>
                        <select id="kommo-add-client-type" class="kommo-senzey-phone-input" required>
                            <option value="">טוען אפשרויות...</option>
                        </select>
                    </div>
                </div>
                <div class="kommo-senzey-form-group" id="kommo-company-field" style="display: none;">
                    <label for="kommo-add-company">שם החברה:</label>
                    <input type="text" id="kommo-add-company" class="kommo-senzey-phone-input">
                </div>
                <div class="kommo-form-row">
                    <div class="kommo-senzey-form-group">
                        <label for="kommo-add-phone">מספר טלפון *:</label>
                        <input type="tel" id="kommo-add-phone" class="kommo-senzey-phone-input" required>
                    </div>
                    <div class="kommo-senzey-form-group kommo-field-email">
                        <label for="kommo-add-email">אימייל:</label>
                        <input type="email" id="kommo-add-email" class="kommo-senzey-phone-input" autocomplete="email">
                        <span class="kommo-email-error" aria-live="polite"></span>
                    </div>
                </div>
                <div class="kommo-senzey-form-group">
                    <label for="kommo-add-note">הערה:</label>
                    <textarea id="kommo-add-note" class="kommo-senzey-phone-input" rows="3" placeholder="הערה שתתווסף לליד"></textarea>
                </div>
                <input type="hidden" id="kommo-add-contact-id" value="">
                <input type="hidden" id="kommo-add-company-id" value="">
                <input type="hidden" id="kommo-add-pipeline-field-enum-id" value="">
                <button class="kommo-senzey-search-btn" id="kommo-add-btn">
                    הוסף ליד ל-Kommo
                </button>
            </div>
            <div id="kommo-add-message"></div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    private function normalize_phone($phone) {
        if (empty($phone)) return '';
        // Remove special characters
        $normalized = preg_replace('/[\s\-\(\)\+]/', '', $phone);
        // Remove 972 prefix and replace with 0
        if (substr($normalized, 0, 3) === '972') {
            $normalized = '0' . substr($normalized, 3);
        }
        // If doesn't start with 0, add it
        if (!empty($normalized) && substr($normalized, 0, 1) !== '0') {
            $normalized = '0' . $normalized;
        }
        return $normalized;
    }
    
    /** 9 ספרות ליבה לחיפוש – מתאים לכל הפורמטים (051…, 972…, +972…, מקפים) */
    private function get_core_nine_digits($phone) {
        $d = preg_replace('/\D/', '', $phone);
        if (strlen($d) >= 12 && substr($d, 0, 3) === '972') {
            return substr($d, 3, 9);
        }
        if (strlen($d) >= 10 && $d[0] === '0') {
            return substr($d, 1, 9);
        }
        return strlen($d) >= 9 ? substr($d, -9) : $d;
    }
    
    private function get_pipelines_data() {
        $cached = get_transient(self::KOMMO_PIPELINES_TRANSIENT);
        if (false !== $cached && is_string($cached)) {
            $data = json_decode($cached, true);
            if (is_array($data)) {
                return $data;
            }
        }
        $token = $this->get_kommo_token();
        $subdomain = $this->get_kommo_subdomain();
        if (empty($token)) {
            return null;
        }
        $url = sprintf('https://%s.kommo.com/api/v4/leads/pipelines', $subdomain);
        $r = wp_remote_get($url, array(
            'timeout' => 30,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
            ),
        ));
        if (is_wp_error($r)) {
            $this->log_error('KOMMO Get Pipelines Error', array(
                'url' => $url,
                'error_code' => $r->get_error_code(),
                'error_message' => $r->get_error_message(),
                'subdomain' => $subdomain
            ));
            return null;
        }
        $response_code = wp_remote_retrieve_response_code($r);
        if ($response_code !== 200) {
            $this->log_error('KOMMO Get Pipelines HTTP Error', array(
                'url' => $url,
                'response_code' => $response_code,
                'subdomain' => $subdomain
            ));
            return null;
        }
        $body = wp_remote_retrieve_body($r);
        $data = json_decode($body, true);
        if (is_array($data)) {
            set_transient(self::KOMMO_PIPELINES_TRANSIENT, $body, self::KOMMO_PIPELINES_TTL);
        }
        return is_array($data) ? $data : null;
    }
    
    private function get_contact_email($contact) {
        if (empty($contact['custom_fields_values']) || !is_array($contact['custom_fields_values'])) {
            return '';
        }
        foreach ($contact['custom_fields_values'] as $f) {
            if (isset($f['field_code']) && $f['field_code'] === 'EMAIL' && !empty($f['values'][0]['value'])) {
                return $f['values'][0]['value'];
            }
        }
        return '';
    }
    
    private function get_company_name($contact) {
        if (empty($contact)) {
            return null;
        }
        if (!empty($contact['company_name'])) {
            return $contact['company_name'];
        }
        if (!empty($contact['_embedded']['companies'][0])) {
            $c = $contact['_embedded']['companies'][0];
            return $c['name'] ?? $c['title'] ?? $c['company_name'] ?? null;
        }
        if (!empty($contact['company']['name'])) {
            return $contact['company']['name'];
        }
        if (!empty($contact['company']['title'])) {
            return $contact['company']['title'];
        }
        return null;
    }
    
    private function get_contact_client_type_enum_id($contact) {
        if (empty($contact['custom_fields_values']) || !is_array($contact['custom_fields_values'])) {
            return null;
        }
        foreach ($contact['custom_fields_values'] as $x) {
            $fid = isset($x['field_id']) ? (int) $x['field_id'] : 0;
            if ($fid === self::CLIENT_TYPE_FIELD_ID && !empty($x['values'][0]['enum_id'])) {
                return (int) $x['values'][0]['enum_id'];
            }
        }
        return null;
    }
    
    private function get_contact_pipeline_enum_id($contact) {
        if (empty($contact['custom_fields_values']) || !is_array($contact['custom_fields_values'])) {
            return null;
        }
        foreach ($contact['custom_fields_values'] as $x) {
            $fid = isset($x['field_id']) ? (int) $x['field_id'] : 0;
            if ($fid === self::PIPELINE_FIELD_ID && !empty($x['values'][0]['enum_id'])) {
                return (int) $x['values'][0]['enum_id'];
            }
        }
        return null;
    }
    
    private function get_pipeline_enum_id_from_name($pipeline_name) {
        if (empty($pipeline_name)) {
            return null;
        }
        $pl = strtolower(trim($pipeline_name));
        foreach (self::PIPELINE_FIELD_NAMES as $eid => $dn) {
            $dn = strtolower(trim((string) $dn));
            if ($dn === $pl) {
                return (int) $eid;
            }
            if ($dn !== '' && (strpos($pl, $dn) !== false || strpos($dn, $pl) !== false)) {
                return (int) $eid;
            }
        }
        return null;
    }
    
    private function fetch_leads_internal($contact_id) {
        $token = $this->get_kommo_token();
        $subdomain = $this->get_kommo_subdomain();
        if (empty($token)) {
            return array();
        }
        $url = sprintf('https://%s.kommo.com/api/v4/contacts/%d/links', $subdomain, (int) $contact_id);
        $r = wp_remote_get($url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array('Authorization' => 'Bearer ' . $token, 'accept' => 'application/json'),
        ));
        if (is_wp_error($r)) {
            return array();
        }
        $body = wp_remote_retrieve_body($r);
        $data = json_decode($body, true);
        $leads = array();
        if (!empty($data['_embedded']['links']) && is_array($data['_embedded']['links'])) {
            foreach ($data['_embedded']['links'] as $link) {
                if (isset($link['to_entity_type']) && $link['to_entity_type'] === 'leads') {
                    $lid = $link['to_entity_id'] ?? $link['id'] ?? null;
                    if ($lid) {
                        $leads[] = array('id' => $lid, 'to_entity_id' => $lid);
                    }
                }
            }
        }
        return $leads;
    }
    
    private function fetch_lead_details_internal($lead_id) {
        $token = $this->get_kommo_token();
        $subdomain = $this->get_kommo_subdomain();
        if (empty($token)) {
            return null;
        }
        $url = sprintf('https://%s.kommo.com/api/v4/leads/%d', $subdomain, (int) $lead_id);
        $r = wp_remote_get($url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array('Authorization' => 'Bearer ' . $token, 'accept' => 'application/json'),
        ));
        if (is_wp_error($r)) {
            return null;
        }
        $body = wp_remote_retrieve_body($r);
        $data = json_decode($body, true);
        return is_array($data) ? $data : null;
    }

    private function extract_lead_from_details($data) {
        if (!is_array($data)) {
            return null;
        }
        if (!empty($data['_embedded']['leads'][0]) && is_array($data['_embedded']['leads'][0])) {
            return $data['_embedded']['leads'][0];
        }
        if (isset($data['pipeline_id']) || isset($data['id'])) {
            return $data;
        }
        return null;
    }

    private function get_statuses_for_pipeline($pipeline_id) {
        $token = $this->get_kommo_token();
        $subdomain = $this->get_kommo_subdomain();
        if (empty($token) || empty($pipeline_id)) {
            return array();
        }
        $url = sprintf('https://%s.kommo.com/api/v4/leads/pipelines/%d', $subdomain, (int) $pipeline_id);
        $r = wp_remote_get($url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'),
        ));
        if (is_wp_error($r)) {
            return array();
        }
        $body = wp_remote_retrieve_body($r);
        $data = json_decode($body, true);
        $map = array();
        if (!empty($data['_embedded']['statuses']) && is_array($data['_embedded']['statuses'])) {
            foreach ($data['_embedded']['statuses'] as $s) {
                $sid = isset($s['id']) ? (int) $s['id'] : null;
                $sname = isset($s['name']) ? (string) $s['name'] : '';
                if ($sid !== null) {
                    $map[$sid] = $sname;
                }
            }
        }
        return $map;
    }
    
    private function fetch_contact_full_internal($contact_id) {
        $token = $this->get_kommo_token();
        $subdomain = $this->get_kommo_subdomain();
        if (empty($token)) {
            return null;
        }
        $url = sprintf('https://%s.kommo.com/api/v4/contacts/%d?with=companies', $subdomain, (int) $contact_id);
        $r = wp_remote_get($url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'),
        ));
        if (is_wp_error($r)) {
            return null;
        }
        $body = wp_remote_retrieve_body($r);
        $data = json_decode($body, true);
        return is_array($data) ? $data : null;
    }
    
    private function process_contacts_for_display($contacts, $phone, $requested_enum_ids) {
        $contacts_by_select = array();
        $requested_enum_ids_str = array_map('strval', $requested_enum_ids);
        foreach ($requested_enum_ids as $eid) {
            $contacts_by_select[(string) $eid] = null;
        }
        
        $pipelines_data = $this->get_pipelines_data();
        $pipeline_id_to_name = array();
        if (is_array($pipelines_data) && !empty($pipelines_data['_embedded']['pipelines']) && is_array($pipelines_data['_embedded']['pipelines'])) {
            foreach ($pipelines_data['_embedded']['pipelines'] as $p) {
                $pipeline_id_to_name[(int) $p['id']] = $p['name'] ?? '';
            }
        }
        $status_map_cache = array();
        $ref_contact = null;
        
        foreach ($contacts as $contact) {
            // בדיקה מוקדמת של pipeline_enum_id - אם יש באיש קשר
            $pipeline_enum_id = $this->get_contact_pipeline_enum_id($contact);
            
            // שליפת הלידים פעם אחת
            $lead_ids = array();
            foreach ($this->fetch_leads_internal($contact['id']) as $l) {
                $lead_ids[] = $l['id'] ?? $l['to_entity_id'];
            }
            
            // אם לא נמצא pipeline_enum_id, ננסה לשלוף מהאיש קשר המלא (רק אם אין לידים)
            if ($pipeline_enum_id === null && empty($lead_ids)) {
                $full = $this->fetch_contact_full_internal($contact['id']);
                if ($full) {
                    $pipeline_enum_id = $this->get_contact_pipeline_enum_id($full);
                }
            }
            
            // אם יש pipeline_enum_id ואנחנו יודעים שהוא לא שייך לפייפלינים שנבחרו, נדלג עליו
            if ($pipeline_enum_id !== null) {
                $eid_key = (string) $pipeline_enum_id;
                if (!in_array($eid_key, $requested_enum_ids_str, true)) {
                    // לא שייך לפייפלינים שנבחרו - נדלג עליו
                    continue;
                }
            }
            
            // אם אין pipeline_enum_id אבל יש לידים, נבדוק את הליד הראשון כדי לדעת את ה-pipeline
            $first_lead_cached = null;
            if ($pipeline_enum_id === null && !empty($lead_ids)) {
                // נבדוק רק את הליד הראשון כדי לדעת את ה-pipeline
                $first_lead_id = $lead_ids[0];
                $first_lead_data = $this->fetch_lead_details_internal($first_lead_id);
                $first_lead = $this->extract_lead_from_details($first_lead_data);
                if ($first_lead && isset($first_lead['pipeline_id'])) {
                    $first_pid = (int) $first_lead['pipeline_id'];
                    $first_sid = (int) (isset($first_lead['status_id']) ? $first_lead['status_id'] : 0);
                    if (!isset($status_map_cache[$first_pid])) {
                        $status_map_cache[$first_pid] = $this->get_statuses_for_pipeline($first_pid);
                    }
                    $first_pname = isset($pipeline_id_to_name[$first_pid]) ? $pipeline_id_to_name[$first_pid] : '';
                    $first_sname = ($first_pid && isset($status_map_cache[$first_pid][$first_sid])) ? $status_map_cache[$first_pid][$first_sid] : '';
                    if ($first_pname) {
                        $pipeline_enum_id = $this->get_pipeline_enum_id_from_name($first_pname);
                    }
                    // שמירת המידע של הליד הראשון כדי לא לשלוף אותו שוב
                    $first_lead_cached = array(
                        'id' => $first_lead_id,
                        'pipeline_id' => $first_pid,
                        'status_id' => $first_sid,
                        'pipeline_name' => $first_pname,
                        'status_name' => $first_sname,
                    );
                }
                // אם ה-pipeline_enum_id לא שייך לפייפלינים שנבחרו, נדלג עליו
                if ($pipeline_enum_id !== null) {
                    $eid_key = (string) $pipeline_enum_id;
                    if (!in_array($eid_key, $requested_enum_ids_str, true)) {
                        continue;
                    }
                }
            }
            
            // אם אין pipeline_enum_id ואין לידים, נדלג עליו
            if ($pipeline_enum_id === null && empty($lead_ids)) {
                continue;
            }
            
            // עכשיו נעבד את כל הלידים (רק אם הגענו עד כאן)
            $enriched_leads = array();
            foreach ($lead_ids as $lid) {
                // אם זה הליד הראשון שכבר טיפלנו בו, נשתמש במידע השמור
                if ($first_lead_cached !== null && $lid === $first_lead_cached['id']) {
                    $enriched_leads[] = $first_lead_cached;
                    continue;
                }
                $ld = $this->fetch_lead_details_internal($lid);
                $lead = $this->extract_lead_from_details($ld);
                if (!$lead) {
                    $enriched_leads[] = array('id' => $lid);
                    continue;
                }
                $pid = (int) (isset($lead['pipeline_id']) ? $lead['pipeline_id'] : 0);
                $sid = (int) (isset($lead['status_id']) ? $lead['status_id'] : 0);
                if ($pid && !isset($status_map_cache[$pid])) {
                    $status_map_cache[$pid] = $this->get_statuses_for_pipeline($pid);
                }
                $pname = isset($pipeline_id_to_name[$pid]) ? $pipeline_id_to_name[$pid] : '';
                $sname = ($pid && isset($status_map_cache[$pid][$sid])) ? $status_map_cache[$pid][$sid] : '';
                $enriched_leads[] = array(
                    'id' => $lid,
                    'pipeline_id' => $pid,
                    'status_id' => $sid,
                    'pipeline_name' => $pname,
                    'status_name' => $sname,
                );
            }
            
            // בדיקה סופית - אם ה-pipeline_enum_id לא שייך לפייפלינים שנבחרו, נדלג
            if ($pipeline_enum_id !== null) {
                $eid_key = (string) $pipeline_enum_id;
                if (!in_array($eid_key, $requested_enum_ids_str, true)) {
                    continue;
                }
            } else {
                // אין pipeline_enum_id - נדלג
                continue;
            }
            
            $eid_key = (string) $pipeline_enum_id;
            if (array_key_exists($eid_key, $contacts_by_select)) {
                $cname = $this->get_company_name($contact);
                $comp_id = null;
                if (!empty($contact['_embedded']['companies'][0]['id'])) {
                    $comp_id = $contact['_embedded']['companies'][0]['id'];
                }
                $contacts_by_select[$eid_key] = array(
                    'contact' => $contact,
                    'leads' => $enriched_leads,
                    'companyName' => $cname ?: '',
                    'companyId' => $comp_id ?: '',
                );
                if ($ref_contact === null) {
                    $ref_contact = $contact;
                }
            }
        }
        
        $ref = array('name' => '', 'email' => '', 'clientType' => null);
        if ($ref_contact) {
            $ref['name'] = $ref_contact['name'] ?? '';
            $ref['email'] = $this->get_contact_email($ref_contact);
            $ref['clientType'] = $this->get_contact_client_type_enum_id($ref_contact);
            if ($ref['clientType'] === null) {
                $full_ref = $this->fetch_contact_full_internal($ref_contact['id']);
                if ($full_ref) {
                    $ref['clientType'] = $this->get_contact_client_type_enum_id($full_ref);
                    $ref['name'] = $full_ref['name'] ?? $ref['name'];
                    $ref['email'] = $this->get_contact_email($full_ref) ?: $ref['email'];
                }
            }
        }
        
        return array('contactsBySelect' => $contacts_by_select, 'ref' => $ref);
    }
    
    public function ajax_search_kommo() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $phone = isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '';
        if (empty($phone)) {
            wp_send_json_error(array('message' => 'מספר טלפון נדרש'));
            return;
        }
        
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        $kommo_secret_key = $this->get_kommo_secret_key();
        $kommo_integration_id = $this->get_kommo_integration_id();
        
        // ניקוי הטוקן - הסרת רווחים ותווים מוזרים
        $kommo_token = trim($kommo_token);
        $kommo_token = preg_replace('/\s+/', '', $kommo_token); // הסרת כל הרווחים
        $kommo_secret_key = trim($kommo_secret_key);
        $kommo_integration_id = trim($kommo_integration_id);
        
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר. אנא הגדר את ההגדרות בתפריט הניהול.'));
            return;
        }
        
        $requested = array('1374942', '1374940', '1374938'); // שירות לקוחות, גרפיקה, הנהלת חשבונות
        if (!empty($_POST['pipelines']) && is_array($_POST['pipelines'])) {
            $requested = array_map('strval', array_values($_POST['pipelines']));
            if (empty($requested)) {
                $requested = array('1374942', '1374940', '1374938'); // שירות לקוחות, גרפיקה, הנהלת חשבונות
            }
        }
        
        $normalized_phone = $this->normalize_phone($phone);
        $query = $this->get_core_nine_digits($phone);
        
        $all_contacts = array();
        $contact_ids = array();
        
        $api_url = sprintf(
            'https://%s.kommo.com/api/v4/contacts?query=%s&limit=250&with=companies',
            urlencode($kommo_subdomain),
            urlencode($query)
        );
        
        // בניית headers
        $headers = array(
            'Authorization' => 'Bearer ' . $kommo_token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        );
        
        // הוספת Secret Key ו-Integration ID אם מוגדרים
        if (!empty($kommo_secret_key)) {
            $headers['X-Secret-Key'] = $kommo_secret_key;
        }
        if (!empty($kommo_integration_id)) {
            $headers['X-Integration-Id'] = $kommo_integration_id;
        }
        
        $response = wp_remote_get($api_url, array(
            'timeout' => 30,
            'sslverify' => true,
            'headers' => $headers
        ));
        
        // טיפול בשגיאות חיבור
        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            $error_code = $response->get_error_code();
            $this->log_error('KOMMO Connection Error', array(
                'url' => $api_url,
                'error_code' => $error_code,
                'error_message' => $error_message,
                'subdomain' => $kommo_subdomain
            ));
            wp_send_json_error(array(
                'message' => 'שגיאה בחיבור ל-KOMMO: ' . $error_message,
                'error_code' => $error_code,
                'debug_info' => array(
                    'url' => $api_url,
                    'subdomain' => $kommo_subdomain
                )
            ));
            return;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        // בדיקת קוד סטטוס
        if ($response_code !== 200) {
            $this->log_error('KOMMO API Error', array(
                'url' => $api_url,
                'response_code' => $response_code,
                'response_body' => $response_body,
                'subdomain' => $kommo_subdomain
            ));
            
            $error_msg = 'שגיאה מ-KOMMO';
            if ($response_code === 401) {
                $error_msg = 'Token לא תקין או פג תוקף. אנא בדוק את ה-Token בהגדרות.';
            } elseif ($response_code === 403) {
                $error_msg = 'אין הרשאה לגשת ל-KOMMO. בדוק את ה-Token וההרשאות.';
            } elseif ($response_code === 404) {
                $error_msg = 'Subdomain לא נמצא. בדוק שהסב-דומיין נכון: ' . $kommo_subdomain;
            } elseif ($response_code >= 500) {
                $error_msg = 'שגיאת שרת ב-KOMMO. נסה שוב מאוחר יותר.';
            }
            
            wp_send_json_error(array(
                'message' => $error_msg . ' (קוד: ' . $response_code . ')',
                'response_code' => $response_code,
                'response_body' => $response_body
            ));
            return;
        }
        
        $data = json_decode($response_body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->log_error('KOMMO JSON Parse Error', array(
                'url' => $api_url,
                'json_error' => json_last_error_msg(),
                'response_body' => substr($response_body, 0, 500)
            ));
            wp_send_json_error(array('message' => 'שגיאה בפענוח תגובה מ-KOMMO'));
            return;
        }
        
        if (!empty($data['_embedded']['contacts']) && is_array($data['_embedded']['contacts'])) {
            foreach ($data['_embedded']['contacts'] as $contact) {
                if (isset($contact['name']) && strpos($contact['name'], '[נמחק - אוחד]') !== false) {
                    continue;
                }
                $has_matching_phone = false;
                if (isset($contact['custom_fields_values']) && is_array($contact['custom_fields_values'])) {
                    foreach ($contact['custom_fields_values'] as $field) {
                        if (!in_array($field['field_code'] ?? '', array('PHONE', 'PHONE_MOBILE', 'PHONE_WORK'), true)) {
                            continue;
                        }
                        if (empty($field['values']) || !is_array($field['values'])) {
                            continue;
                        }
                        foreach ($field['values'] as $pv) {
                            if ($this->normalize_phone($pv['value'] ?? '') === $normalized_phone) {
                                $has_matching_phone = true;
                                break 2;
                            }
                        }
                    }
                }
                if ($has_matching_phone && !in_array($contact['id'], $contact_ids)) {
                    $all_contacts[] = $contact;
                    $contact_ids[] = $contact['id'];
                }
            }
        }
        
        $contacts_by_select = array();
        foreach ($requested as $eid) {
            $contacts_by_select[$eid] = null;
        }
        $ref = array('name' => '', 'email' => '', 'clientType' => null);
        
        if (!empty($all_contacts)) {
            $out = $this->process_contacts_for_display($all_contacts, $phone, $requested);
            $contacts_by_select = $out['contactsBySelect'];
            $ref = $out['ref'];
        }
        
        wp_send_json_success(array(
            'processed' => true,
            'contactsBySelect' => $contacts_by_select,
            'ref' => $ref,
            'phone' => $phone,
        ));
    }
    
    // Add lead to Kommo - full implementation
    public function ajax_add_lead() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        // Get form data
        $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';
        $phone = isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '';
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        $company = isset($_POST['company']) ? sanitize_text_field($_POST['company']) : '';
        $lead_type = isset($_POST['lead_type']) ? sanitize_text_field($_POST['lead_type']) : 'person';
        $client_type = isset($_POST['client_type']) ? intval($_POST['client_type']) : 0;
        $pipeline_id = isset($_POST['pipeline_id']) ? intval($_POST['pipeline_id']) : 0;
        $status_id = isset($_POST['status_id']) ? intval($_POST['status_id']) : 0;
        $pipeline_field_enum_id = isset($_POST['pipeline_field_enum_id']) ? intval($_POST['pipeline_field_enum_id']) : 0;
        $note = isset($_POST['note']) ? sanitize_textarea_field($_POST['note']) : '';
        $contact_id = isset($_POST['contact_id']) ? intval($_POST['contact_id']) : 0;
        $company_id = isset($_POST['company_id']) ? intval($_POST['company_id']) : 0;
        
        if (empty($name) || empty($phone)) {
            wp_send_json_error(array('message' => 'שם ומספר טלפון נדרשים'));
            return;
        }
        
        if (empty($pipeline_id) || empty($status_id)) {
            wp_send_json_error(array('message' => 'Pipeline ו-Status נדרשים'));
            return;
        }
        
        // Get Kommo settings
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר. אנא הגדר את ההגדרות בתפריט הניהול.'));
            return;
        }
        
        $contact_id_result = $contact_id;
        $final_company_id = $company_id; // Store company_id for later use
        
        // 1. Create or update contact
        if (empty($contact_id)) {
            // Create new contact
            $contact_data = array(
                'name' => $name,
                'custom_fields_values' => array()
            );
            
            // Add phone
            if (!empty($phone)) {
                $contact_data['custom_fields_values'][] = array(
                    'field_code' => 'PHONE',
                    'values' => array(array('value' => $phone, 'enum_code' => 'WORK'))
                );
            }
            
            // Add email
            if (!empty($email)) {
                $contact_data['custom_fields_values'][] = array(
                    'field_code' => 'EMAIL',
                    'values' => array(array('value' => $email, 'enum_code' => 'WORK'))
                );
            }
            
            // Add client type
            if (!empty($client_type)) {
                $contact_data['custom_fields_values'][] = array(
                    'field_id' => 2083806, // CLIENT_TYPE_FIELD_ID
                    'values' => array(array('enum_id' => $client_type))
                );
            }
            
            // Add pipeline field
            if (!empty($pipeline_field_enum_id)) {
                $contact_data['custom_fields_values'][] = array(
                    'field_id' => 2094550, // PIPELINE_FIELD_ID
                    'values' => array(array('enum_id' => $pipeline_field_enum_id))
                );
            }
            
            // Create contact first (without company)
            $api_url = sprintf('https://%s.kommo.com/api/v4/contacts', urlencode($kommo_subdomain));
            
            $response = wp_remote_post($api_url, array(
                'timeout' => 15,
                'sslverify' => true,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $kommo_token,
                    'Content-Type' => 'application/json'
                ),
                'body' => json_encode(array($contact_data))
            ));
            
            if (is_wp_error($response)) {
                wp_send_json_error(array('message' => 'שגיאה ביצירת איש קשר: ' . $response->get_error_message()));
                return;
            }
            
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);
            
            if ($data && isset($data['_embedded']['contacts'][0]['id'])) {
                $contact_id_result = $data['_embedded']['contacts'][0]['id'];
            } else {
                wp_send_json_error(array('message' => 'שגיאה ביצירת איש קשר', 'data' => $data));
                return;
            }
            
            // Create company and link it to contact if provided
            if (!empty($company) && strpos(strtolower($lead_type), 'פרטי') === false) {
                // If company_id is provided, use it; otherwise create new company
                if (empty($final_company_id)) {
                    // Create new company
                    $company_data = array(
                        'name' => $company
                    );
                    
                    $api_url = sprintf('https://%s.kommo.com/api/v4/companies', urlencode($kommo_subdomain));
                    
                    $response = wp_remote_post($api_url, array(
                        'timeout' => 15,
                        'sslverify' => true,
                        'headers' => array(
                            'Authorization' => 'Bearer ' . $kommo_token,
                            'Content-Type' => 'application/json'
                        ),
                        'body' => json_encode(array($company_data))
                    ));
                    
                    if (!is_wp_error($response)) {
                        $body = wp_remote_retrieve_body($response);
                        $company_result = json_decode($body, true);
                        if ($company_result && isset($company_result['_embedded']['companies'][0]['id'])) {
                            $final_company_id = $company_result['_embedded']['companies'][0]['id'];
                        }
                    }
                }
                
                // Link company to contact using Links API
                if (!empty($final_company_id)) {
                    $link_data = array(
                        array(
                            'to_entity_id' => $final_company_id,
                            'to_entity_type' => 'companies'
                        )
                    );
                    
                    $api_url = sprintf('https://%s.kommo.com/api/v4/contacts/%d/link', urlencode($kommo_subdomain), $contact_id_result);
                    
                    wp_remote_post($api_url, array(
                        'timeout' => 15,
                        'sslverify' => true,
                        'headers' => array(
                            'Authorization' => 'Bearer ' . $kommo_token,
                            'Content-Type' => 'application/json'
                        ),
                        'body' => json_encode($link_data)
                    ));
                }
            }
        } else {
            // Update existing contact
            $update_data = array(
                'custom_fields_values' => array()
            );
            
            if (!empty($email)) {
                $update_data['custom_fields_values'][] = array(
                    'field_code' => 'EMAIL',
                    'values' => array(array('value' => $email, 'enum_code' => 'WORK'))
                );
            }
            
            if (!empty($client_type)) {
                $update_data['custom_fields_values'][] = array(
                    'field_id' => 2083806,
                    'values' => array(array('enum_id' => $client_type))
                );
            }
            
            if (!empty($pipeline_field_enum_id)) {
                $update_data['custom_fields_values'][] = array(
                    'field_id' => 2094550,
                    'values' => array(array('enum_id' => $pipeline_field_enum_id))
                );
            }
            
            if (!empty($update_data['custom_fields_values'])) {
                $api_url = sprintf('https://%s.kommo.com/api/v4/contacts/%d', urlencode($kommo_subdomain), $contact_id);
                
                wp_remote_request($api_url, array(
                    'method' => 'PATCH',
                    'timeout' => 15,
                    'sslverify' => true,
                    'headers' => array(
                        'Authorization' => 'Bearer ' . $kommo_token,
                        'Content-Type' => 'application/json'
                    ),
                    'body' => json_encode($update_data)
                ));
            }
            
            // Handle company for existing contact
            if (!empty($company) && strpos(strtolower($lead_type), 'פרטי') === false) {
                // If company_id is provided, use it; otherwise create new company
                if (empty($final_company_id)) {
                    // Create new company
                    $company_data = array(
                        'name' => $company
                    );
                    
                    $api_url = sprintf('https://%s.kommo.com/api/v4/companies', urlencode($kommo_subdomain));
                    
                    $response = wp_remote_post($api_url, array(
                        'timeout' => 15,
                        'sslverify' => true,
                        'headers' => array(
                            'Authorization' => 'Bearer ' . $kommo_token,
                            'Content-Type' => 'application/json'
                        ),
                        'body' => json_encode(array($company_data))
                    ));
                    
                    if (!is_wp_error($response)) {
                        $body = wp_remote_retrieve_body($response);
                        $company_result = json_decode($body, true);
                        if ($company_result && isset($company_result['_embedded']['companies'][0]['id'])) {
                            $final_company_id = $company_result['_embedded']['companies'][0]['id'];
                        }
                    }
                }
                
                // Link company to contact using Links API
                if (!empty($final_company_id)) {
                    $link_data = array(
                        array(
                            'to_entity_id' => $final_company_id,
                            'to_entity_type' => 'companies'
                        )
                    );
                    
                    $api_url = sprintf('https://%s.kommo.com/api/v4/contacts/%d/link', urlencode($kommo_subdomain), $contact_id);
                    
                    wp_remote_post($api_url, array(
                        'timeout' => 15,
                        'sslverify' => true,
                        'headers' => array(
                            'Authorization' => 'Bearer ' . $kommo_token,
                            'Content-Type' => 'application/json'
                        ),
                        'body' => json_encode($link_data)
                    ));
                }
            }
        }
        
        // 2. Create lead
        $is_private = (strpos(strtolower($lead_type), 'פרטי') !== false);
        $lead_name = (!$is_private && !empty($company)) ? $company : $name;
        
        $lead_data = array(
            'name' => $lead_name,
            'status_id' => $status_id,
            'pipeline_id' => $pipeline_id,
            '_embedded' => array(
                'contacts' => array(
                    array(
                        'id' => $contact_id_result,
                        'is_main' => true
                    )
                )
            )
        );
        
        $api_url = sprintf('https://%s.kommo.com/api/v4/leads', urlencode($kommo_subdomain));
        
        $response = wp_remote_post($api_url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $kommo_token,
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode(array($lead_data))
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'שגיאה ביצירת ליד: ' . $response->get_error_message()));
            return;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        $lead_id = null;
        if ($data && isset($data['_embedded']['leads'][0]['id'])) {
            $lead_id = $data['_embedded']['leads'][0]['id'];
        } else {
            wp_send_json_error(array('message' => 'שגיאה ביצירת ליד', 'data' => $data));
            return;
        }
        
        // 3. Link company to lead if provided
        if (!empty($final_company_id) && !empty($lead_id) && !empty($company) && strpos(strtolower($lead_type), 'פרטי') === false) {
            $link_data = array(
                array(
                    'to_entity_id' => $final_company_id,
                    'to_entity_type' => 'companies'
                )
            );
            
            $api_url = sprintf('https://%s.kommo.com/api/v4/leads/%d/link', urlencode($kommo_subdomain), $lead_id);
            
            wp_remote_post($api_url, array(
                'timeout' => 15,
                'sslverify' => true,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $kommo_token,
                    'Content-Type' => 'application/json'
                ),
                'body' => json_encode($link_data)
            ));
        }
        
        // 4. Add note if provided
        if (!empty($note) && !empty($lead_id)) {
            $note_data = array(
                array(
                    'entity_id' => $lead_id,
                    'note_type' => 'common',
                    'text' => $note
                )
            );
            
            $api_url = sprintf('https://%s.kommo.com/api/v4/leads/notes', urlencode($kommo_subdomain));
            
            wp_remote_post($api_url, array(
                'timeout' => 10,
                'sslverify' => true,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $kommo_token,
                    'Content-Type' => 'application/json'
                ),
                'body' => json_encode($note_data)
            ));
        }
        
        $lead_url = sprintf('https://%s.kommo.com/leads/detail/%d', $kommo_subdomain, $lead_id);
        
        wp_send_json_success(array(
            'message' => 'ליד נוסף בהצלחה ל-Kommo',
            'contact_id' => $contact_id_result,
            'lead_id' => $lead_id,
            'lead_url' => $lead_url
        ));
    }
    
    // Get full contact data - to get all custom fields
    public function ajax_get_contact_full() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $contact_id = isset($_POST['contact_id']) ? intval($_POST['contact_id']) : 0;
        
        if (empty($contact_id)) {
            wp_send_json_error(array('message' => 'ID של איש קשר נדרש'));
            return;
        }
        
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר'));
            return;
        }
        
        // Get full contact data with companies - exactly like original (line 980)
        $api_url = sprintf('https://%s.kommo.com/api/v4/contacts/%d?with=companies', urlencode($kommo_subdomain), $contact_id);
        
        $response = wp_remote_get($api_url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $kommo_token,
                'Content-Type' => 'application/json'
            )
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'שגיאה בשליפת נתוני איש קשר'));
            return;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if ($data) {
            wp_send_json_success($data);
        } else {
            wp_send_json_error(array('message' => 'לא נמצאו נתונים'));
        }
    }
    
    // Get leads for a contact - exactly like original findLeadsByContact
    public function ajax_get_leads() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $contact_id = isset($_POST['contact_id']) ? intval($_POST['contact_id']) : 0;
        
        if (empty($contact_id)) {
            wp_send_json_error(array('message' => 'ID של איש קשר נדרש'));
            return;
        }
        
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר'));
            return;
        }
        
        // Get linked leads using /contacts/CONTACT_ID/links endpoint
        $api_url = sprintf('https://%s.kommo.com/api/v4/contacts/%d/links', urlencode($kommo_subdomain), $contact_id);
        
        $response = wp_remote_get($api_url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $kommo_token,
                'accept' => 'application/json'
            )
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_success(array('leads' => array()));
            return;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        $leads = array();
        
        // The /links endpoint returns links in _embedded.links
        // Filter for leads: to_entity_type === "leads"
        if ($data && isset($data['_embedded']['links']) && !empty($data['_embedded']['links'])) {
            foreach ($data['_embedded']['links'] as $link) {
                if (isset($link['to_entity_type']) && $link['to_entity_type'] === 'leads') {
                    // Store the lead ID - could be in to_entity_id or id field
                    $lead_id = isset($link['to_entity_id']) ? $link['to_entity_id'] : (isset($link['id']) ? $link['id'] : null);
                    if ($lead_id) {
                        $leads[] = array('id' => $lead_id, 'to_entity_id' => $lead_id);
                    }
                }
            }
        }
        
        wp_send_json_success(array('leads' => $leads));
    }
    
    // Get lead details by ID
    public function ajax_get_lead_details() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $lead_id = isset($_POST['lead_id']) ? intval($_POST['lead_id']) : 0;
        
        if (empty($lead_id)) {
            wp_send_json_error(array('message' => 'ID של ליד נדרש'));
            return;
        }
        
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר'));
            return;
        }
        
        // Get lead details
        $api_url = sprintf('https://%s.kommo.com/api/v4/leads/%d', urlencode($kommo_subdomain), $lead_id);
        
        $response = wp_remote_get($api_url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $kommo_token,
                'accept' => 'application/json'
            )
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'שגיאה בשליפת פרטי ליד'));
            return;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if ($data) {
            wp_send_json_success($data);
        } else {
            wp_send_json_error(array('message' => 'לא נמצאו נתונים'));
        }
    }
    
    public function ajax_get_pipelines() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $kommo_token = $this->get_kommo_token();
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר'));
            return;
        }
        
        $data = $this->get_pipelines_data();
        if ($data === null) {
            wp_send_json_error(array('message' => 'שגיאה בשליפת pipelines'));
            return;
        }
        
        wp_send_json_success($data);
    }
    
    public function ajax_get_statuses() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $pipeline_id = isset($_POST['pipeline_id']) ? intval($_POST['pipeline_id']) : 0;
        
        if (empty($pipeline_id)) {
            wp_send_json_error(array('message' => 'ID של pipeline נדרש'));
            return;
        }
        
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר'));
            return;
        }
        
        $api_url = sprintf('https://%s.kommo.com/api/v4/leads/pipelines/%d', urlencode($kommo_subdomain), $pipeline_id);
        
        $response = wp_remote_get($api_url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $kommo_token,
                'Content-Type' => 'application/json'
            )
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'שגיאה: ' . $response->get_error_message()));
            return;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        wp_send_json_success($data);
    }
    
    public function ajax_get_client_types() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר'));
            return;
        }
        
        $api_url = sprintf('https://%s.kommo.com/api/v4/contacts/custom_fields/2083806', urlencode($kommo_subdomain));
        
        $response = wp_remote_get($api_url, array(
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $kommo_token,
                'Content-Type' => 'application/json'
            )
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'שגיאה: ' . $response->get_error_message()));
            return;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        wp_send_json_success($data);
    }
    
    public function ajax_update_lead() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $lead_id = isset($_POST['lead_id']) ? intval($_POST['lead_id']) : 0;
        $pipeline_id = isset($_POST['pipeline_id']) ? intval($_POST['pipeline_id']) : 0;
        $status_id = isset($_POST['status_id']) ? intval($_POST['status_id']) : 0;
        $note = isset($_POST['note']) ? sanitize_textarea_field($_POST['note']) : '';
        
        if (empty($lead_id) || empty($pipeline_id) || empty($status_id)) {
            wp_send_json_error(array('message' => 'ID של ליד, Pipeline ו-Status נדרשים'));
            return;
        }
        
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר'));
            return;
        }
        
        // Update lead
        $lead_data = array(
            'status_id' => $status_id,
            'pipeline_id' => $pipeline_id
        );
        
        $api_url = sprintf('https://%s.kommo.com/api/v4/leads/%d', urlencode($kommo_subdomain), $lead_id);
        
        $response = wp_remote_request($api_url, array(
            'method' => 'PATCH',
            'timeout' => 15,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $kommo_token,
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($lead_data)
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'שגיאה בעדכון ליד: ' . $response->get_error_message()));
            return;
        }
        
        // Add note if provided
        if (!empty($note)) {
            $note_data = array(
                array(
                    'entity_id' => $lead_id,
                    'note_type' => 'common',
                    'text' => $note
                )
            );
            
            $api_url = sprintf('https://%s.kommo.com/api/v4/leads/notes', urlencode($kommo_subdomain));
            
            wp_remote_post($api_url, array(
                'timeout' => 10,
                'sslverify' => true,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $kommo_token,
                    'Content-Type' => 'application/json'
                ),
                'body' => json_encode($note_data)
            ));
        }
        
        $lead_url = sprintf('https://%s.kommo.com/leads/detail/%d', $kommo_subdomain, $lead_id);
        
        wp_send_json_success(array(
            'message' => 'ליד עודכן בהצלחה',
            'lead_id' => $lead_id,
            'lead_url' => $lead_url
        ));
    }
    
    public function ajax_add_lead_note() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $lead_id = isset($_POST['lead_id']) ? intval($_POST['lead_id']) : 0;
        $note = isset($_POST['note']) ? sanitize_textarea_field($_POST['note']) : '';
        
        if (empty($lead_id) || empty($note)) {
            wp_send_json_error(array('message' => 'ID של ליד והערה נדרשים'));
            return;
        }
        
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        
        if (empty($kommo_token)) {
            wp_send_json_error(array('message' => 'Token של Kommo לא הוגדר'));
            return;
        }
        
        $note_data = array(
            array(
                'entity_id' => $lead_id,
                'note_type' => 'common',
                'text' => $note
            )
        );
        
        $api_url = sprintf('https://%s.kommo.com/api/v4/leads/notes', urlencode($kommo_subdomain));
        
        $response = wp_remote_post($api_url, array(
            'timeout' => 10,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $kommo_token,
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($note_data)
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'שגיאה בהוספת הערה: ' . $response->get_error_message()));
            return;
        }
        
        $lead_url = sprintf('https://%s.kommo.com/leads/detail/%d', $kommo_subdomain, $lead_id);
        
        wp_send_json_success(array(
            'message' => 'הערה נוספה בהצלחה',
            'lead_id' => $lead_id,
            'lead_url' => $lead_url
        ));
    }
    
    // Test connection to KOMMO
    public function ajax_test_connection() {
        check_ajax_referer('kommo_search_nonce', 'nonce');
        
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        $kommo_secret_key = $this->get_kommo_secret_key();
        $kommo_integration_id = $this->get_kommo_integration_id();
        
        // ניקוי הטוקן - הסרת רווחים ותווים מוזרים
        $kommo_token = trim($kommo_token);
        $kommo_token = preg_replace('/\s+/', '', $kommo_token); // הסרת כל הרווחים
        $kommo_secret_key = trim($kommo_secret_key);
        $kommo_integration_id = trim($kommo_integration_id);
        
        if (empty($kommo_token)) {
            wp_send_json_error(array(
                'message' => 'Token לא הוגדר',
                'status' => 'error',
                'details' => 'אנא הזן Token בהגדרות'
            ));
            return;
        }
        
        if (empty($kommo_subdomain)) {
            wp_send_json_error(array(
                'message' => 'Subdomain לא הוגדר',
                'status' => 'error',
                'details' => 'אנא הזן Subdomain בהגדרות'
            ));
            return;
        }
        
        // בדיקת חיבור - ננסה לשלוף pipelines
        // הערה: KOMMO משתמש ב-api-c.kommo.com או ב-subdomain.kommo.com
        // ננסה קודם עם subdomain.kommo.com
        $api_url = sprintf('https://%s.kommo.com/api/v4/leads/pipelines', urlencode($kommo_subdomain));
        
        // בדיקה שהטוקן לא ריק לפני הבדיקה
        if (empty($kommo_token) || strlen(trim($kommo_token)) < 50) {
            wp_send_json_error(array(
                'message' => 'טוקן לא תקין',
                'status' => 'error',
                'details' => 'הטוקן ריק או קצר מדי. אורך: ' . strlen($kommo_token) . ' תווים',
                'test_result' => $debug_info
            ));
            return;
        }
        
        // דיבוג - בדיקת הטוקן
        $token_length = strlen($kommo_token);
        $token_preview = substr($kommo_token, 0, 20) . '...' . substr($kommo_token, -10);
        $token_first_chars = substr($kommo_token, 0, 10);
        $token_last_chars = substr($kommo_token, -10);
        
        // בדיקה אם הטוקן מתחיל ב-"eyJ" (JWT token)
        $is_jwt_like = (substr($kommo_token, 0, 3) === 'eyJ');
        
        // בדיקה אם הטוקן נראה נחתך (JWT אמור להיות ארוך מאוד - לפחות 400+ תווים)
        $token_seems_truncated = false;
        $token_warning = '';
        
        // בדיקת מבנה JWT - אמור להיות 3 חלקים מופרדים בנקודות
        $token_parts = explode('.', $kommo_token);
        $token_parts_count = count($token_parts);
        
        if ($token_parts_count < 3) {
            $token_seems_truncated = true;
            $token_warning = '⚠️⚠️⚠️ הטוקן נחתך! JWT token אמור להיות מורכב מ-3 חלקים מופרדים בנקודות, אבל נמצאו רק ' . $token_parts_count . ' חלקים!<br>';
            $token_warning .= 'הטוקן הנוכחי מסתיים ב: <code>' . esc_html(substr($kommo_token, -50)) . '</code><br>';
            $token_warning .= '<strong style="color: #dc3545;">זה מסביר למה מקבלים שגיאת 401!</strong><br><br>';
            $token_warning .= '<strong>איך לתקן:</strong><br>';
            $token_warning .= '1. היכנס ל-KOMMO → הגדרות → אינטגרציות → API<br>';
            $token_warning .= '2. צור Token חדש<br>';
            $token_warning .= '3. העתק את כל הטוקן כולל הסוף המלא (הוא אמור להסתיים בסימנים ארוכים מאוד)<br>';
            $token_warning .= '4. ודא שהעתקת את כל הטוקן - הוא אמור להיות ארוך מאוד (500+ תווים)';
        } elseif ($is_jwt_like && $token_length < 400) {
            $token_seems_truncated = true;
            $token_warning = '⚠️ הטוקן נראה נחתך! JWT token אמור להיות ארוך מאוד (400+ תווים). אורך נוכחי: ' . $token_length . ' תווים. ודא שהעתקת את כל הטוקן כולל הסוף המלא.';
        } elseif (count($token_parts) === 3 && strlen($token_parts[2]) < 100) {
            $token_seems_truncated = true;
            $token_warning = '⚠️ הטוקן נראה נחתך! החלק השלישי של ה-JWT קצר מדי (' . strlen($token_parts[2]) . ' תווים). החלק השלישי אמור להיות ארוך מאוד (100+ תווים). ודא שהעתקת את כל הטוקן כולל הסוף המלא.';
        }
        
        $debug_info = array(
            'token_length' => $token_length,
            'token_preview' => $token_preview,
            'token_first_chars' => $token_first_chars,
            'token_last_chars' => $token_last_chars,
            'is_jwt_like' => $is_jwt_like,
            'token_seems_truncated' => $token_seems_truncated,
            'token_warning' => $token_warning,
            'token_parts_count' => $token_parts_count,
            'token_has_3_parts' => ($token_parts_count === 3),
            'first_part_length' => isset($token_parts[0]) ? strlen($token_parts[0]) : 0,
            'second_part_length' => isset($token_parts[1]) ? strlen($token_parts[1]) : 0,
            'third_part_length' => isset($token_parts[2]) ? strlen($token_parts[2]) : 0,
            'third_part_preview' => isset($token_parts[2]) ? substr($token_parts[2], 0, 20) . '...' . substr($token_parts[2], -10) : 'N/A',
            'subdomain' => $kommo_subdomain,
            'url' => $api_url,
            'authorization_header' => 'Bearer ' . substr($kommo_token, 0, 30) . '...',
            'has_secret_key' => !empty($kommo_secret_key),
            'has_integration_id' => !empty($kommo_integration_id),
            'secret_key_length' => !empty($kommo_secret_key) ? strlen($kommo_secret_key) : 0,
            'integration_id' => $kommo_integration_id,
            'wordpress_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'site_url' => home_url()
        );
        
        // ניסיון עם cURL ישיר אם זמין (לבדיקה) - זה יכול לעזור אם יש בעיה עם wp_remote_get
        $curl_test_result = null;
        if (function_exists('curl_init')) {
            // בדיקה שהטוקן לא ריק או נחתך
            $token_for_curl = trim($kommo_token);
            if (empty($token_for_curl)) {
                $debug_info['curl_warning'] = 'טוקן ריק ב-cURL test!';
            }
            
            // בדיקה שהטוקן לא נחתך (JWT אמור להיות ארוך מאוד)
            $token_parts_curl = explode('.', $token_for_curl);
            if (count($token_parts_curl) < 3) {
                $debug_info['curl_warning'] = 'טוקן נחתך ב-cURL test! נמצאו רק ' . count($token_parts_curl) . ' חלקים במקום 3';
            } elseif (count($token_parts_curl) === 3 && strlen($token_parts_curl[2]) < 50) {
                $debug_info['curl_warning'] = 'טוקן נראה נחתך ב-cURL test! חלק שלישי: ' . strlen($token_parts_curl[2]) . ' תווים (אמור להיות 100+)';
            }
            
            $curl_headers = array(
                'Authorization: Bearer ' . $token_for_curl,
                'Content-Type: application/json',
                'Accept: application/json'
            );
            
            if (!empty($kommo_secret_key)) {
                $curl_headers[] = 'X-Secret-Key: ' . $kommo_secret_key;
            }
            if (!empty($kommo_integration_id)) {
                $curl_headers[] = 'X-Integration-Id: ' . $kommo_integration_id;
            }
            
            // לוג של ה-URL וה-headers (ללא הטוקן המלא)
            $token_source = defined('KOMMO_TOKEN') ? 'wp-config.php' : (get_option('kommo_token', '') ? 'options' : 'default');
            $debug_info['curl_request_details'] = array(
                'url' => $api_url,
                'headers_count' => count($curl_headers),
                'token_length' => strlen($token_for_curl),
                'token_parts_count' => count($token_parts_curl),
                'token_starts_with' => substr($token_for_curl, 0, 10),
                'token_ends_with' => substr($token_for_curl, -10),
                'token_source' => $token_source,
                'has_secret_key' => !empty($kommo_secret_key),
                'has_integration_id' => !empty($kommo_integration_id),
                'third_part_length' => isset($token_parts_curl[2]) ? strlen($token_parts_curl[2]) : 0
            );
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $api_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $curl_headers);
            curl_setopt($ch, CURLOPT_HEADER, true);
            curl_setopt($ch, CURLOPT_VERBOSE, false);
            
            $curl_response = curl_exec($ch);
            $curl_http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl_error = curl_error($ch);
            $curl_info = curl_getinfo($ch);
            $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            curl_close($ch);
            
            $curl_response_body = '';
            $curl_response_headers = '';
            if ($curl_response && $header_size > 0) {
                $curl_response_headers = substr($curl_response, 0, $header_size);
                $curl_response_body = substr($curl_response, $header_size);
            } elseif ($curl_response) {
                $curl_response_body = $curl_response;
            }
            
            // ניסיון לפרש את ה-response body
            $curl_error_data = null;
            $curl_error_message = '';
            if (!empty($curl_response_body)) {
                $curl_error_data = json_decode($curl_response_body, true);
                if (is_array($curl_error_data)) {
                    if (isset($curl_error_data['detail'])) {
                        $curl_error_message = $curl_error_data['detail'];
                    } elseif (isset($curl_error_data['message'])) {
                        $curl_error_message = $curl_error_data['message'];
                    } elseif (isset($curl_error_data['error'])) {
                        $curl_error_message = $curl_error_data['error'];
                    }
                }
            }
            
            // בדיקת ה-headers שנשלחו בפועל
            $actual_headers_sent = array();
            foreach ($curl_headers as $header) {
                // הסתרת הטוקן המלא מהלוג
                if (strpos($header, 'Authorization:') === 0) {
                    $actual_headers_sent[] = 'Authorization: Bearer ' . substr($kommo_token, 0, 30) . '...[' . ($token_length - 30) . ' more chars]';
                } else {
                    $actual_headers_sent[] = $header;
                }
            }
            
            $curl_test_result = array(
                'http_code' => $curl_http_code,
                'has_error' => !empty($curl_error),
                'error' => $curl_error,
                'response_length' => strlen($curl_response_body),
                'success' => ($curl_http_code === 200 && empty($curl_error)),
                'response_preview' => substr($curl_response_body, 0, 500),
                'response_full' => $curl_response_body,
                'response_headers' => $curl_response_headers,
                'headers_sent' => $actual_headers_sent,
                'headers_sent_count' => count($curl_headers),
                'error_message_from_api' => $curl_error_message,
                'error_data' => $curl_error_data,
                'curl_info' => array(
                    'total_time' => isset($curl_info['total_time']) ? $curl_info['total_time'] : 'N/A',
                    'connect_time' => isset($curl_info['connect_time']) ? $curl_info['connect_time'] : 'N/A',
                    'ssl_verify_result' => isset($curl_info['ssl_verify_result']) ? $curl_info['ssl_verify_result'] : 'N/A',
                    'http_code' => isset($curl_info['http_code']) ? $curl_info['http_code'] : 'N/A',
                    'primary_ip' => isset($curl_info['primary_ip']) ? $curl_info['primary_ip'] : 'N/A',
                    'primary_port' => isset($curl_info['primary_port']) ? $curl_info['primary_port'] : 'N/A',
                    'url' => isset($curl_info['url']) ? $curl_info['url'] : 'N/A',
                    'content_type' => isset($curl_info['content_type']) ? $curl_info['content_type'] : 'N/A'
                )
            );
            
            $debug_info['curl_test'] = $curl_test_result;
            
            // אם cURL עובד, נשתמש בו במקום wp_remote_get
            if ($curl_http_code === 200 && empty($curl_error)) {
                // נשתמש ב-cURL response
                $response = array(
                    'headers' => array(),
                    'body' => $curl_response_body,
                    'response' => array(
                        'code' => 200,
                        'message' => 'OK'
                    )
                );
                $response = (object) $response;
                $response->headers = new stdClass();
            }
        }
        
        // בניית headers
        $headers = array(
            'Authorization' => 'Bearer ' . $kommo_token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        );
        
        // הוספת Secret Key ו-Integration ID אם מוגדרים
        if (!empty($kommo_secret_key)) {
            $headers['X-Secret-Key'] = $kommo_secret_key;
        }
        if (!empty($kommo_integration_id)) {
            $headers['X-Integration-Id'] = $kommo_integration_id;
        }
        
        // אם cURL עבד, נדלג על wp_remote_get
        if (!isset($response) || !is_object($response) || !isset($response->body)) {
            $start_time = microtime(true);
            $response = wp_remote_get($api_url, array(
                'timeout' => 30,
                'sslverify' => true,
                'headers' => $headers,
                'user-agent' => 'WordPress/' . get_bloginfo('version') . '; ' . home_url(),
                'redirection' => 5,
                'httpversion' => '1.1'
            ));
            $end_time = microtime(true);
        } else {
            $end_time = microtime(true);
            $start_time = $end_time - 0.1; // אם השתמשנו ב-cURL, נשתמש בזמן משוער
        }
        $response_time = round(($end_time - $start_time) * 1000, 2);
        
        $test_result = array(
            'url' => $api_url,
            'subdomain' => $kommo_subdomain,
            'response_time_ms' => $response_time,
            'timestamp' => current_time('mysql')
        );
        
        // טיפול בתגובה - אם זה cURL response או wp_remote_get response
        if (is_object($response) && isset($response->body)) {
            // זה cURL response
            $response_code = isset($response->response['code']) ? $response->response['code'] : 200;
            $response_body = $response->body;
            $response_headers = isset($response->headers) ? $response->headers : new stdClass();
            $is_wp_error = false;
        } elseif (is_wp_error($response)) {
            $is_wp_error = true;
            $error_message = $response->get_error_message();
            $error_code = $response->get_error_code();
            
            // אם יש cURL test result, נציג אותו
            $curl_info_msg = '';
            if ($curl_test_result && $curl_test_result['success']) {
                $curl_info_msg = ' (⚠️ הערה: cURL ישיר עבד בהצלחה! יכול להיות שיש בעיה עם wp_remote_get)';
            }
            
            $this->log_error('KOMMO Connection Test Failed', array_merge($test_result, array_merge($debug_info, array(
                'error_code' => $error_code,
                'error_message' => $error_message,
                'curl_test' => $curl_test_result
            ))));
            
            wp_send_json_error(array(
                'message' => 'שגיאה בחיבור ל-KOMMO' . $curl_info_msg,
                'status' => 'error',
                'details' => $error_message,
                'error_code' => $error_code,
                'test_result' => array_merge($test_result, $debug_info),
                'curl_test' => $curl_test_result
            ));
            return;
        } else {
            // זה wp_remote_get response רגיל
            $is_wp_error = false;
            $response_code = wp_remote_retrieve_response_code($response);
            $response_body = wp_remote_retrieve_body($response);
            $response_headers = wp_remote_retrieve_headers($response);
            
            // בדיקת headers שנשלחו בפועל
            $sent_headers = array();
            if (is_array($response) && isset($response['http_response'])) {
                $http_response = $response['http_response'];
                if (method_exists($http_response, 'get_response_object')) {
                    $response_obj = $http_response->get_response_object();
                    if (isset($response_obj->raw)) {
                        // נסה לחלץ את ה-headers שנשלחו
                        $sent_headers['raw_request'] = substr($response_obj->raw, 0, 1000);
                    }
                }
            }
            
            $debug_info['wp_remote_get_headers'] = array(
                'request_headers' => $headers,
                'response_headers' => is_object($response_headers) ? $response_headers->getAll() : (is_array($response_headers) ? $response_headers : array()),
                'sent_headers' => $sent_headers
            );
        }
        
        if ($response_code !== 200) {
            $error_details = 'קוד שגיאה: ' . $response_code;
            $debug_details = '';
            
            if ($response_code === 401) {
                $error_details = 'Token לא תקין או פג תוקף';
                $debug_details = 'אורך Token: ' . $token_length . ' תווים. ראשית: ' . $token_first_chars;
                
                // הוספת אזהרה אם הטוקן נראה נחתך
                if (!empty($token_warning)) {
                    $debug_details .= '<br><br><strong style="color: #dc3545;">' . $token_warning . '</strong>';
                }
                
                // נסה לבדוק אם יש בעיה עם הטוקן
                if ($token_length < 100) {
                    $debug_details .= '<br>⚠️ Token נראה קצר מדי - אמור להיות ארוך יותר';
                }
                
                // אם גם cURL מחזיר 401, זה אומר שהבעיה היא בטוקן או ב-subdomain
                if ($curl_test_result && $curl_test_result['http_code'] === 401) {
                    $debug_details .= '<br><br><div style="background: #fff3cd; padding: 15px; border-right: 3px solid #ffc107; border-radius: 4px; margin-top: 10px;">';
                    $debug_details .= '<strong style="color: #dc3545;">⚠️ גם cURL ישיר מחזיר 401 - זה אומר שהבעיה היא בטוקן או ב-Subdomain, לא ב-WordPress!</strong><br><br>';
                    $debug_details .= '<strong>מה לבדוק:</strong><br>';
                    $debug_details .= '1. ודא שהטוקן לא פג תוקף ב-KOMMO<br>';
                    $debug_details .= '2. ודא שה-Subdomain נכון: <strong>' . esc_html($kommo_subdomain) . '</strong><br>';
                    $debug_details .= '3. ודא שהטוקן נוצר עבור החשבון הנכון ב-KOMMO<br>';
                    $debug_details .= '4. נסה ליצור Token חדש ב-KOMMO עם הרשאות מלאות<br>';
                    if ($curl_test_result['error_message_from_api']) {
                        $debug_details .= '<br><strong>הודעת שגיאה מ-API:</strong> <span style="color: #dc3545;">' . esc_html($curl_test_result['error_message_from_api']) . '</span><br>';
                    }
                    if ($curl_test_result['curl_info'] && isset($curl_test_result['curl_info']['url'])) {
                        $debug_details .= '<br><strong>URL שנשלח:</strong> <code>' . esc_html($curl_test_result['curl_info']['url']) . '</code><br>';
                    }
                    $debug_details .= '</div>';
                }
            } elseif ($response_code === 403) {
                $error_details = 'אין הרשאה לגשת ל-KOMMO';
            } elseif ($response_code === 404) {
                $error_details = 'Subdomain לא נמצא: ' . $kommo_subdomain;
            }
            
            // ניסיון לפרש את התגובה
            $error_data = json_decode($response_body, true);
            $error_message_from_api = '';
            if (is_array($error_data) && !empty($error_data['error'])) {
                $error_message_from_api = $error_data['error'];
            } elseif (is_array($error_data) && !empty($error_data['message'])) {
                $error_message_from_api = $error_data['message'];
            }
            
            // בדיקה נוספת - אולי הבעיה היא עם ה-URL או ה-subdomain
            $url_check = parse_url($api_url);
            $debug_info['url_parsed'] = array(
                'scheme' => $url_check['scheme'] ?? 'N/A',
                'host' => $url_check['host'] ?? 'N/A',
                'path' => $url_check['path'] ?? 'N/A'
            );
            
            // בדיקה אם הטוקן נראה תקין
            if (!$is_jwt_like && $token_length < 100) {
                $debug_details .= ' (⚠️ Token לא נראה כמו JWT token תקין)';
            }
            
            // אם cURL עבד אבל wp_remote_get לא, זה יכול להיות בעיה עם WordPress או plugins
            if ($curl_test_result && $curl_test_result['success'] && $response_code !== 200) {
                $debug_details .= ' (⚠️ cURL ישיר עבד אבל wp_remote_get נכשל - יכול להיות שיש plugin שמשנה את ה-headers)';
            }
            
            // בדיקת plugins שעלולים להשפיע
            $active_plugins = get_option('active_plugins', array());
            $suspicious_plugins = array();
            foreach ($active_plugins as $plugin) {
                $plugin_name = strtolower($plugin);
                if (strpos($plugin_name, 'security') !== false || 
                    strpos($plugin_name, 'firewall') !== false ||
                    strpos($plugin_name, 'waf') !== false ||
                    strpos($plugin_name, 'cloudflare') !== false ||
                    strpos($plugin_name, 'wordfence') !== false ||
                    strpos($plugin_name, 'sucuri') !== false) {
                    $suspicious_plugins[] = $plugin;
                }
            }
            // המידע הזה כבר נכלל ב-debug_info למעלה
            
            $this->log_error('KOMMO Connection Test Failed', array_merge($test_result, array_merge($debug_info, array(
                'response_code' => $response_code,
                'response_body' => substr($response_body, 0, 1000),
                'error_from_api' => $error_message_from_api,
                'response_headers' => $response_headers ? (is_object($response_headers) ? $response_headers->getAll() : $response_headers) : array(),
                'curl_test' => $curl_test_result
            ))));
            
            $suggestions = array(
                '1. ודא שהטוקן הועתק במלואו (כולל תחילתו וסופו)',
                '2. בדוק שהטוקן לא פג תוקף ב-KOMMO',
                '3. ודא שה-Subdomain נכון: ' . $kommo_subdomain,
                '4. נסה ליצור Token חדש ב-KOMMO',
                '5. בדוק שהטוקן נוצר עבור החשבון הנכון'
            );
            
            if ($curl_test_result && $curl_test_result['success']) {
                $suggestions[] = '6. ⚠️ cURL ישיר עבד - יכול להיות שיש plugin שמשנה את ה-headers של wp_remote_get';
                $suggestions[] = '7. נסה להשבית זמנית plugins של אבטחה/security';
            }
            
            if (!empty($suspicious_plugins)) {
                $suggestions[] = '8. ⚠️ נמצאו plugins שעלולים להשפיע: ' . implode(', ', $suspicious_plugins);
            }
            
            // הוספת אזהרה על טוקן נחתך אם יש
            if (!empty($token_warning)) {
                $error_details = $token_warning . '<br><br>' . $error_details;
            }
            
            wp_send_json_error(array(
                'message' => 'שגיאה בחיבור ל-KOMMO',
                'status' => 'error',
                'details' => $error_details,
                'debug_info' => $debug_details,
                'api_error' => $error_message_from_api,
                'response_code' => $response_code,
                'response_body' => substr($response_body, 0, 500),
                'test_result' => array_merge($test_result, $debug_info),
                'curl_test' => $curl_test_result,
                'token_warning' => !empty($token_warning) ? $token_warning : '',
                'suggestions' => $suggestions
            ));
            return;
        }
        
        $data = json_decode($response_body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->log_error('KOMMO Connection Test - JSON Parse Error', array_merge($test_result, array(
                'json_error' => json_last_error_msg()
            )));
            
            wp_send_json_error(array(
                'message' => 'שגיאה בפענוח תגובה מ-KOMMO',
                'status' => 'error',
                'details' => json_last_error_msg(),
                'test_result' => $test_result
            ));
            return;
        }
        
        $pipelines_count = 0;
        if (!empty($data['_embedded']['pipelines']) && is_array($data['_embedded']['pipelines'])) {
            $pipelines_count = count($data['_embedded']['pipelines']);
        }
        
        // שמירת בדיקה מוצלחת
        set_transient('kommo_last_test', array_merge($test_result, array(
            'pipelines_count' => $pipelines_count,
            'status' => 'success',
            'timestamp' => current_time('mysql')
        )), 3600);
        
        wp_send_json_success(array(
            'message' => 'החיבור ל-KOMMO תקין!',
            'status' => 'success',
            'details' => sprintf('נמצאו %d pipelines. זמן תגובה: %s ms', $pipelines_count, $response_time),
            'pipelines_count' => $pipelines_count,
            'test_result' => $test_result
        ));
    }
    
    // Log errors for debugging
    private function log_error($message, $context = array(), $level = 'error') {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return;
        }
        
        $log_entry = array(
            'timestamp' => current_time('mysql'),
            'level' => $level,
            'message' => $message,
            'context' => $context,
            'site_url' => get_site_url()
        );
        
        // שמירה ב-transient לבדיקה אחרונה
        set_transient('kommo_last_error', $log_entry, 3600);
        
        // כתיבה ל-WordPress debug log
        if (function_exists('error_log')) {
            error_log('KOMMO Plugin [' . $level . ']: ' . $message . ' | Context: ' . json_encode($context));
        }
    }
    
    // Admin menu
    public function add_admin_menu() {
        add_options_page(
            'הגדרות Kommo Senzey Search',
            'Kommo Senzey Search',
            'manage_options',
            'kommo-senzey-search',
            array($this, 'render_settings_page')
        );
        
        // טעינת jQuery בדף ההגדרות שלנו
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }
    
    public function enqueue_admin_scripts($hook) {
        // טען רק בדף ההגדרות שלנו
        if ($hook !== 'settings_page_kommo-senzey-search') {
            return;
        }
        
        // ודא ש-jQuery נטען
        wp_enqueue_script('jquery');
    }
    
    // Register settings
    public function register_settings() {
        register_setting('kommo_senzey_settings', 'kommo_senzey_account', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'plusdesign'
        ));
        register_setting('kommo_senzey_settings', 'kommo_senzey_username', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'plusdesign64327'
        ));
        register_setting('kommo_senzey_settings', 'kommo_senzey_password', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ));
        register_setting('kommo_senzey_settings', 'kommo_token', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_kommo_token'), // פונקציה מותאמת אישית שלא תחתוך את הטוקן
            'default' => ''
        ));
        register_setting('kommo_senzey_settings', 'kommo_subdomain', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'plusdesign24'
        ));
    }
    
    // פונקציה מותאמת אישית לניקוי הטוקן - לא תחתוך אותו ולא תסיר תווים תקינים
    public function sanitize_kommo_token($token) {
        if (empty($token)) {
            return '';
        }
        // רק ניקוי רווחים - לא נסיר תווים אחרים כי הם חלק מה-JWT
        $token = trim($token);
        $token = preg_replace('/\s+/', '', $token); // הסרת כל הרווחים בלבד
        // לא נשתמש ב-sanitize_text_field כי זה עלול לחתוך או להסיר תווים תקינים כמו +, /, =
        return $token;
    }
    
    // Render settings page
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Save settings
        if (isset($_POST['submit']) && check_admin_referer('kommo_senzey_settings')) {
            update_option('kommo_senzey_account', sanitize_text_field($_POST['kommo_senzey_account']));
            update_option('kommo_senzey_username', sanitize_text_field($_POST['kommo_senzey_username']));
            
            // Only update password if a new one was provided
            if (!empty($_POST['kommo_senzey_password'])) {
                update_option('kommo_senzey_password', sanitize_text_field($_POST['kommo_senzey_password']));
            }
            
            // ניקוי הטוקן לפני שמירה - הסרת רווחים ותווים מוזרים
            $kommo_token = isset($_POST['kommo_token']) ? $_POST['kommo_token'] : '';
            // לא להשתמש ב-sanitize_text_field כי זה עלול לחתוך את הטוקן
            $kommo_token = trim($kommo_token);
            $kommo_token = preg_replace('/\s+/', '', $kommo_token); // הסרת כל הרווחים
            
            // בדיקה שהטוקן לא נחתך - JWT אמור להיות 3 חלקים מופרדים בנקודות
            $token_parts = explode('.', $kommo_token);
            if (count($token_parts) < 3) {
                // הטוקן נחתך - נסה לקבל אותו שוב מ-raw POST
                $raw_token = isset($_POST['kommo_token']) ? $_POST['kommo_token'] : '';
                if (!empty($raw_token)) {
                    $raw_token = trim($raw_token);
                    $raw_token = preg_replace('/\s+/', '', $raw_token);
                    $raw_parts = explode('.', $raw_token);
                    if (count($raw_parts) >= count($token_parts)) {
                        $kommo_token = $raw_token;
                    }
                }
                
                // אם עדיין נחתך, נציג הודעה
                $token_parts_check = explode('.', $kommo_token);
                if (count($token_parts_check) < 3) {
                    echo '<div class="notice notice-error"><p><strong>⚠️ אזהרה:</strong> הטוקן שנשמר נראה נחתך! נמצאו רק ' . count($token_parts_check) . ' חלקים במקום 3. אורך: ' . strlen($kommo_token) . ' תווים. ודא שהעתקת את כל הטוקן כולל הסוף המלא (הוא אמור להיות 500+ תווים).</p></div>';
                }
            }
            
            // בדיקה שהטוקן לא קצר מדי
            if (strlen($kommo_token) < 100) {
                echo '<div class="notice notice-error"><p><strong>⚠️ אזהרה:</strong> הטוקן קצר מדי (' . strlen($kommo_token) . ' תווים). JWT token אמור להיות ארוך מאוד (500+ תווים).</p></div>';
            }
            
            update_option('kommo_token', $kommo_token);
            
            $kommo_subdomain = isset($_POST['kommo_subdomain']) ? sanitize_text_field($_POST['kommo_subdomain']) : '';
            $kommo_subdomain = trim($kommo_subdomain);
            update_option('kommo_subdomain', $kommo_subdomain);
            
            // שמירת Secret Key ו-Integration ID
            $kommo_secret_key = isset($_POST['kommo_secret_key']) ? trim($_POST['kommo_secret_key']) : '';
            $kommo_secret_key = preg_replace('/\s+/', '', $kommo_secret_key); // הסרת רווחים
            update_option('kommo_secret_key', $kommo_secret_key);
            
            $kommo_integration_id = isset($_POST['kommo_integration_id']) ? trim($_POST['kommo_integration_id']) : '';
            $kommo_integration_id = preg_replace('/\s+/', '', $kommo_integration_id); // הסרת רווחים
            update_option('kommo_integration_id', $kommo_integration_id);
            
            echo '<div class="notice notice-success"><p>ההגדרות נשמרו בהצלחה!</p></div>';
        }
        
        $account = get_option('kommo_senzey_account', 'plusdesign');
        $username = get_option('kommo_senzey_username', 'plusdesign64327');
        $password = get_option('kommo_senzey_password', '');
        $kommo_token = $this->get_kommo_token();
        $kommo_subdomain = $this->get_kommo_subdomain();
        $kommo_secret_key = get_option('kommo_secret_key', '');
        $kommo_integration_id = get_option('kommo_integration_id', '');
        ?>
        <div class="wrap">
            <h1>הגדרות Kommo Senzey Search</h1>
            <form method="post" action="">
                <?php wp_nonce_field('kommo_senzey_settings'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="kommo_senzey_account">שם חשבון Senzey:</label>
                        </th>
                        <td>
                            <input type="text" id="kommo_senzey_account" name="kommo_senzey_account" value="<?php echo esc_attr($account); ?>" class="regular-text" />
                            <p class="description">לדוגמה: plusdesign</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kommo_senzey_username">שם משתמש:</label>
                        </th>
                        <td>
                            <input type="text" id="kommo_senzey_username" name="kommo_senzey_username" value="<?php echo esc_attr($username); ?>" class="regular-text" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kommo_senzey_password">סיסמה:</label>
                        </th>
                        <td>
                            <input type="password" id="kommo_senzey_password" name="kommo_senzey_password" value="" class="regular-text" placeholder="<?php echo $password ? 'הסיסמה נשמרת - השאר ריק אם אינך רוצה לשנות' : 'הזן סיסמה'; ?>" />
                            <p class="description">השאר ריק אם אינך רוצה לשנות את הסיסמה הקיימת</p>
                        </td>
                    </tr>
                </table>
                
                <h2>הגדרות Kommo</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="kommo_subdomain">Subdomain של Kommo:</label>
                        </th>
                        <td>
                            <input type="text" id="kommo_subdomain" name="kommo_subdomain" value="<?php echo esc_attr($kommo_subdomain); ?>" class="regular-text" />
                            <p class="description">לדוגמה: plusdesign24 (רק את החלק שלפני .kommo.com)</p>
                            <p class="description" style="color: #666; font-size: 12px; margin-top: 5px;">
                                <strong>הערה:</strong> הדומיין של האתר (order.plusdesign.co.il) לא משפיע על החיבור ל-KOMMO. 
                                החיבור נעשה ישירות ל-API של KOMMO באמצעות ה-Subdomain וה-Token שמוגדרים כאן.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kommo_token">Token של Kommo:</label>
                        </th>
                        <td>
                            <textarea id="kommo_token" name="kommo_token" rows="4" class="large-text code" style="font-family: monospace; font-size: 11px; width: 100%; max-width: 800px; word-break: break-all;"><?php echo esc_textarea($kommo_token); ?></textarea>
                            <p class="description">Token מ-Kommo API - העתק את כל הטוקן כולל תחילתו וסופו</p>
                            <?php if (!empty($kommo_token)): 
                                $token_clean = trim(preg_replace('/\s+/', '', $kommo_token));
                                $token_length = strlen($token_clean);
                                $token_parts = explode('.', $token_clean);
                                $token_parts_count = count($token_parts);
                            ?>
                                <div style="background: #f8f9fa; padding: 15px; border-radius: 4px; margin-top: 10px;">
                                    <p class="description" style="color: #666; font-size: 12px; margin: 0;">
                                        <strong>אורך Token:</strong> <?php echo $token_length; ?> תווים
                                        <?php if ($token_length < 400): ?>
                                            <span style="color: #dc3545; font-weight: bold;">⚠️ Token קצר מדי!</span>
                                        <?php endif; ?>
                                    </p>
                                    <p class="description" style="color: #666; font-size: 12px; margin: 5px 0 0 0;">
                                        <strong>מספר חלקים:</strong> <?php echo $token_parts_count; ?> (אמור להיות 3!)
                                        <?php if ($token_parts_count < 3): ?>
                                            <span style="color: #dc3545; font-weight: bold;">⚠️⚠️⚠️ הטוקן נחתך!</span>
                                        <?php elseif ($token_parts_count === 3): ?>
                                            <?php 
                                            $third_part_length = strlen($token_parts[2]);
                                            if ($third_part_length < 100): ?>
                                                <span style="color: #dc3545; font-weight: bold;">⚠️ החלק השלישי קצר מדי (<?php echo $third_part_length; ?> תווים, אמור להיות 100+)</span>
                                            <?php else: ?>
                                                <span style="color: #28a745;">✅ נראה תקין</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </p>
                                    <?php if ($token_parts_count < 3 || ($token_parts_count === 3 && strlen($token_parts[2]) < 100)): ?>
                                        <div style="background: #fff3cd; padding: 15px; border-right: 4px solid #ffc107; border-radius: 4px; margin-top: 10px;">
                                            <strong style="color: #856404;">⚠️ הטוקן נחתך!</strong><br>
                                            JWT token אמור להיות מורכב מ-<strong>3 חלקים</strong> מופרדים בנקודות, אבל נמצאו רק <strong><?php echo $token_parts_count; ?> חלקים</strong>.<br><br>
                                            <strong>איך לתקן:</strong><br>
                                            1. היכנס ל-KOMMO → הגדרות → אינטגרציות → API<br>
                                            2. צור Token חדש<br>
                                            3. העתק את כל הטוקן כולל הסוף המלא (הוא אמור להסתיים בסימנים ארוכים מאוד - 100+ תווים)<br>
                                            4. ודא שהעתקת את כל הטוקן - הוא אמור להיות ארוך מאוד (500+ תווים)<br>
                                            5. הטוקן אמור להסתיים בחלק שלישי ארוך מאוד, לא ב-"ZXAiOjE5MjYzNz" או "ODY2OTg3NCwibmJmIjoxNzY4NjY5ODc0LCJleHAiOjE5MjYzNz"
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <p class="description" style="color: #666; font-size: 12px; margin-top: 5px;">
                                <strong>טיפ:</strong> ודא שהעתקת את כל הטוקן כולל תחילתו וסופו. הטוקן אמור להיות ארוך מאוד (מאות תווים).
                            </p>
                            <div style="background: #e7f3ff; padding: 15px; border-right: 4px solid #2196F3; border-radius: 4px; margin-top: 10px;">
                                <strong style="color: #1976D2;">💡 המלצה: הגדר טוקן קבוע ב-wp-config.php</strong><br>
                                זה הכי יציב ומונע בעיות של טוקן שנחתך או משתנה בין סביבות.<br><br>
                                <strong>איך לעשות:</strong><br>
                                1. פתח את הקובץ <code>wp-config.php</code> בשרת<br>
                                2. הוסף לפני השורה <code>/* That's all, stop editing! */</code>:<br>
                                <code style="display: block; background: white; padding: 10px; margin: 10px 0; border-radius: 4px; font-size: 11px;">
                                define('KOMMO_TOKEN', 'הטוקן המלא שלך כאן - כולל כל 3 החלקים');<br>
                                define('KOMMO_SUBDOMAIN', 'plusdesign24');<br>
                                define('KOMMO_SECRET_KEY', 'L9QtR3B5WuNNmQTLoCPtY1XMcSbI1qruty0iLoXfslYzVkRAal3H51tuABv49dKX');<br>
                                define('KOMMO_INTEGRATION_ID', '6e168781-5fc4-4a10-9c20-9cc7046f1ab6');
                                </code>
                                3. שמור את הקובץ<br>
                                4. הטוקן מההגדרות כאן יישתמש בטוקן מ-wp-config.php אוטומטית
                            </div>
                            <p class="description" style="color: #dc3545; font-size: 12px; margin-top: 5px; padding: 10px; background: #fff3cd; border-right: 3px solid #ffc107; border-radius: 4px;">
                                <strong>⚠️ אם מקבלים שגיאת 401:</strong><br>
                                1. ודא שהטוקן לא פג תוקף<br>
                                2. נסה ליצור Token חדש ב-KOMMO:<br>
                                &nbsp;&nbsp;&nbsp;• היכנס ל-KOMMO → הגדרות → אינטגרציות → API<br>
                                &nbsp;&nbsp;&nbsp;• צור Token חדש עם הרשאות: crm, files, notifications<br>
                                3. ודא שהעתקת את כל הטוקן (מתחיל ב-"eyJ" ומסתיים בסימנים ארוכים)<br>
                                4. בדוק שה-Subdomain נכון (רק החלק שלפני .kommo.com)
                            </p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <input type="submit" name="submit" id="submit" class="button button-primary" value="שמור הגדרות" />
                    <button type="button" id="kommo-test-connection" class="button" style="margin-right: 10px;">🔍 בדוק חיבור ל-KOMMO</button>
                </p>
            </form>
            
            <div id="kommo-test-result" style="margin-top: 20px; padding: 15px; border-radius: 4px; display: none;"></div>
            
            <hr />
            
            <h2>תיעוד תקלות אחרונות</h2>
            <div id="kommo-error-log" style="background: #f5f5f5; padding: 15px; border-radius: 4px; max-height: 300px; overflow-y: auto;">
                <?php
                $last_error = get_transient('kommo_last_error');
                if ($last_error) {
                    echo '<div style="margin-bottom: 10px;">';
                    echo '<strong>תאריך:</strong> ' . esc_html($last_error['timestamp']) . '<br>';
                    echo '<strong>רמה:</strong> ' . esc_html($last_error['level']) . '<br>';
                    echo '<strong>הודעה:</strong> ' . esc_html($last_error['message']) . '<br>';
                    if (!empty($last_error['context'])) {
                        echo '<strong>פרטים:</strong><pre style="background: white; padding: 10px; border-radius: 4px; overflow-x: auto;">' . esc_html(print_r($last_error['context'], true)) . '</pre>';
                    }
                    echo '</div>';
                } else {
                    echo '<p style="color: #666;">אין תיעוד תקלות אחרונות</p>';
                }
                ?>
            </div>
            
            <hr />
            
            <h2>איך להשתמש בתוסף</h2>
            <h3>Shortcodes זמינים:</h3>
            <ol>
                <li><strong>טופס מלא עם כל הלשוניות:</strong>
                    <code>[kommo_senzey_search]</code>
                    <br>או עם כותרת מותאמת: <code>[kommo_senzey_search title="חיפוש לקוח"]</code>
                </li>
                <li><strong>הוספת ליד ל-Kommo בלבד:</strong>
                    <code>[kommo_add_lead]</code>
                    <br>או עם כותרת מותאמת: <code>[kommo_add_lead title="הוסף ליד חדש"]</code>
                </li>
            </ol>
        </div>
        
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            var ajaxurl = '<?php echo admin_url('admin-ajax.php'); ?>';
            
            function escapeHtml(text) {
                if (!text) return '';
                var map = {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                };
                return text.replace(/[&<>"']/g, function(m) { return map[m]; });
            }
            
            $('#kommo-test-connection').on('click', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var $result = $('#kommo-test-result');
                
                $btn.prop('disabled', true).text('בודק...');
                $result.hide().empty();
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'kommo_test_connection',
                        nonce: '<?php echo wp_create_nonce('kommo_search_nonce'); ?>'
                    },
                    success: function(response) {
                        $btn.prop('disabled', false).text('🔍 בדוק חיבור ל-KOMMO');
                        
                        if (response.success) {
                            $result.html(
                                '<div style="background: #d4edda; color: #155724; padding: 15px; border: 1px solid #c3e6cb; border-radius: 4px;">' +
                                '<strong>✅ ' + (response.data.message || 'החיבור תקין') + '</strong><br>' +
                                '<small>' + (response.data.details || '') + '</small>' +
                                (response.data.test_result ? '<br><small style="color: #666;">זמן תגובה: ' + response.data.test_result.response_time_ms + 'ms</small>' : '') +
                                '</div>'
                            ).show();
                        } else {
                            var errorHtml = '<div style="background: #f8d7da; color: #721c24; padding: 15px; border: 1px solid #f5c6cb; border-radius: 4px;">' +
                                '<strong>❌ ' + (response.data.message || 'שגיאה בחיבור') + '</strong><br>' +
                                '<small>' + (response.data.details || '') + '</small>';
                            
                            if (response.data.debug_info) {
                                errorHtml += '<br><br><details style="margin-top: 10px;"><summary style="cursor: pointer; color: #721c24; font-weight: bold;">📊 מידע דיבוג מפורט</summary>';
                                errorHtml += '<div style="background: white; padding: 15px; border-radius: 4px; margin-top: 10px; font-size: 11px;">';
                                
                                // מידע בסיסי על הטוקן
                                if (response.data.debug_info.token_length) {
                                    errorHtml += '<strong>אורך Token:</strong> ' + response.data.debug_info.token_length + ' תווים<br>';
                                }
                                if (response.data.debug_info.token_parts_count !== undefined) {
                                    errorHtml += '<strong>מספר חלקים ב-Token:</strong> ' + response.data.debug_info.token_parts_count + ' (אמור להיות 3!)<br>';
                                    if (response.data.debug_info.token_parts_count < 3) {
                                        errorHtml += '<div style="color: #dc3545; margin: 10px 0; padding: 15px; background: #fff3cd; border-right: 4px solid #dc3545; border-radius: 4px;">';
                                        errorHtml += '<strong style="font-size: 14px;">⚠️⚠️⚠️ הטוקן נחתך!</strong><br>';
                                        errorHtml += 'JWT token אמור להיות מורכב מ-3 חלקים מופרדים בנקודות, אבל נמצאו רק ' + response.data.debug_info.token_parts_count + ' חלקים!<br>';
                                        errorHtml += 'זה מסביר למה מקבלים שגיאת 401 "Invalid user name or password"!<br><br>';
                                        errorHtml += '<strong>איך לתקן:</strong><br>';
                                        errorHtml += '1. היכנס ל-KOMMO → הגדרות → אינטגרציות → API<br>';
                                        errorHtml += '2. צור Token חדש<br>';
                                        errorHtml += '3. העתק את כל הטוקן כולל הסוף המלא (הוא אמור להסתיים בסימנים ארוכים מאוד - 100+ תווים)<br>';
                                        errorHtml += '4. ודא שהעתקת את כל הטוקן - הוא אמור להיות ארוך מאוד (500+ תווים)<br>';
                                        errorHtml += '5. הטוקן אמור להסתיים בחלק שלישי ארוך מאוד, לא ב-"ZXAiOjE5MjYzNz"';
                                        errorHtml += '</div>';
                                    }
                                }
                                if (response.data.debug_info.token_preview) {
                                    errorHtml += '<strong>Token Preview:</strong> <code>' + escapeHtml(response.data.debug_info.token_preview) + '</code><br>';
                                }
                                if (response.data.debug_info.third_part_length !== undefined && response.data.debug_info.third_part_length > 0) {
                                    errorHtml += '<strong>אורך החלק השלישי:</strong> ' + response.data.debug_info.third_part_length + ' תווים (אמור להיות 100+ תווים)<br>';
                                    if (response.data.debug_info.third_part_length < 100) {
                                        errorHtml += '<span style="color: #dc3545;">⚠️ החלק השלישי קצר מדי!</span><br>';
                                    }
                                }
                                if (response.data.debug_info.token_warning) {
                                    errorHtml += '<div style="color: #dc3545; margin: 10px 0; padding: 10px; background: #fff3cd; border-radius: 4px;">' + response.data.debug_info.token_warning + '</div>';
                                }
                                
                                // מידע על PHP
                                if (response.data.debug_info.php_config) {
                                    errorHtml += '<br><strong>הגדרות PHP:</strong><br>';
                                    errorHtml += '• allow_url_fopen: ' + (response.data.debug_info.php_config.allow_url_fopen ? '✅ כן' : '❌ לא') + '<br>';
                                    errorHtml += '• cURL זמין: ' + (response.data.debug_info.php_config.curl_enabled ? '✅ כן' : '❌ לא') + '<br>';
                                    errorHtml += '• גרסת PHP: ' + (response.data.debug_info.php_version || 'N/A') + '<br>';
                                    errorHtml += '• גרסת WordPress: ' + (response.data.debug_info.wordpress_version || 'N/A') + '<br>';
                                }
                                
                                // מידע על cURL test
                                if (response.data.curl_test) {
                                    errorHtml += '<br><strong>בדיקת cURL ישיר:</strong><br>';
                                    errorHtml += '• קוד HTTP: ' + response.data.curl_test.http_code + '<br>';
                                    errorHtml += '• הצלחה: ' + (response.data.curl_test.success ? '✅ כן' : '❌ לא') + '<br>';
                                    if (response.data.curl_test.error) {
                                        errorHtml += '• שגיאת cURL: ' + escapeHtml(response.data.curl_test.error) + '<br>';
                                    }
                                    if (response.data.curl_test.error_message_from_api) {
                                        errorHtml += '• הודעת שגיאה מ-API: <strong style="color: #dc3545;">' + escapeHtml(response.data.curl_test.error_message_from_api) + '</strong><br>';
                                    }
                                    if (response.data.curl_test.curl_info) {
                                        errorHtml += '• זמן חיבור: ' + (response.data.curl_test.curl_info.connect_time || 'N/A') + 's<br>';
                                        errorHtml += '• IP: ' + (response.data.curl_test.curl_info.primary_ip || 'N/A') + '<br>';
                                        errorHtml += '• URL שנשלח: ' + escapeHtml(response.data.curl_test.curl_info.url || 'N/A') + '<br>';
                                        if (response.data.curl_test.curl_info.ssl_verify_result !== 'N/A' && response.data.curl_test.curl_info.ssl_verify_result !== 0) {
                                            errorHtml += '• ⚠️ SSL Verify Result: ' + response.data.curl_test.curl_info.ssl_verify_result + ' (אמור להיות 0)<br>';
                                        }
                                    }
                                    if (response.data.curl_test.headers_sent && response.data.curl_test.headers_sent.length > 0) {
                                        errorHtml += '<br><strong>Headers שנשלחו:</strong><br>';
                                        for (var i = 0; i < response.data.curl_test.headers_sent.length; i++) {
                                            errorHtml += '• <code style="font-size: 10px;">' + escapeHtml(response.data.curl_test.headers_sent[i]) + '</code><br>';
                                        }
                                    }
                                    if (response.data.curl_test.response_preview) {
                                        errorHtml += '<br><details><summary style="cursor: pointer; color: #721c24;">הצג תגובת שרת מ-cURL</summary>';
                                        errorHtml += '<pre style="background: white; padding: 10px; border-radius: 4px; overflow-x: auto; margin-top: 5px; font-size: 10px; max-height: 200px; overflow-y: auto;">' + 
                                            escapeHtml(response.data.curl_test.response_preview) + '</pre></details>';
                                    }
                                }
                                
                                // מידע על plugins
                                if (response.data.debug_info.suspicious_plugins && response.data.debug_info.suspicious_plugins.length > 0) {
                                    errorHtml += '<br><strong>⚠️ Plugins שעלולים להשפיע:</strong><br>';
                                    for (var i = 0; i < response.data.debug_info.suspicious_plugins.length; i++) {
                                        errorHtml += '• ' + escapeHtml(response.data.debug_info.suspicious_plugins[i]) + '<br>';
                                    }
                                }
                                
                                // מידע על filters
                                if (response.data.debug_info.wp_filters) {
                                    var hasFilters = false;
                                    for (var key in response.data.debug_info.wp_filters) {
                                        if (response.data.debug_info.wp_filters[key]) {
                                            if (!hasFilters) {
                                                errorHtml += '<br><strong>⚠️ WordPress Filters פעילים:</strong><br>';
                                                hasFilters = true;
                                            }
                                            errorHtml += '• ' + key + '<br>';
                                        }
                                    }
                                }
                                
                                // מידע על proxy/CDN
                                if (response.data.debug_info.proxy_check) {
                                    var hasProxy = false;
                                    if (response.data.debug_info.proxy_check.HTTP_X_FORWARDED_FOR !== 'N/A' || 
                                        response.data.debug_info.proxy_check.HTTP_CF_RAY !== 'N/A') {
                                        errorHtml += '<br><strong>🌐 Proxy/CDN מזוהה:</strong><br>';
                                        if (response.data.debug_info.proxy_check.HTTP_X_FORWARDED_FOR !== 'N/A') {
                                            errorHtml += '• X-Forwarded-For: ' + escapeHtml(response.data.debug_info.proxy_check.HTTP_X_FORWARDED_FOR) + '<br>';
                                        }
                                        if (response.data.debug_info.proxy_check.HTTP_CF_RAY !== 'N/A') {
                                            errorHtml += '• Cloudflare Ray: ' + escapeHtml(response.data.debug_info.proxy_check.HTTP_CF_RAY) + '<br>';
                                        }
                                    }
                                }
                                
                                errorHtml += '</div></details>';
                            }
                            
                            if (response.data.api_error) {
                                errorHtml += '<br><small style="color: #721c24;"><strong>הודעת שגיאה מ-API:</strong> ' + response.data.api_error + '</small>';
                            }
                            
                            if (response.data.response_body) {
                                errorHtml += '<br><br><details style="margin-top: 10px;"><summary style="cursor: pointer; color: #721c24; font-weight: bold;">הצג תגובת שרת (למתקדמים)</summary>' +
                                    '<pre style="background: white; padding: 10px; border-radius: 4px; overflow-x: auto; margin-top: 5px; font-size: 11px;">' + 
                                    escapeHtml(response.data.response_body) + '</pre></details>';
                            }
                            
                            if (response.data.response_code) {
                                errorHtml += '<br><small style="color: #666;">קוד שגיאה: ' + response.data.response_code + '</small>';
                            }
                            
                            if (response.data.suggestions && response.data.suggestions.length > 0) {
                                errorHtml += '<br><br><strong style="font-size: 12px;">הצעות לפתרון:</strong><ul style="margin: 10px 0; padding-right: 20px;">';
                                for (var i = 0; i < response.data.suggestions.length; i++) {
                                    errorHtml += '<li style="margin: 5px 0;"><small>' + escapeHtml(response.data.suggestions[i]) + '</small></li>';
                                }
                                errorHtml += '</ul>';
                            }
                            
                            errorHtml += '</div>';
                            $result.html(errorHtml).show();
                        }
                    },
                    error: function(xhr, status, error) {
                        $btn.prop('disabled', false).text('🔍 בדוק חיבור ל-KOMMO');
                        $result.html(
                            '<div style="background: #f8d7da; color: #721c24; padding: 15px; border: 1px solid #f5c6cb; border-radius: 4px;">' +
                            '<strong>❌ שגיאה בבדיקת החיבור</strong><br>' +
                            '<small>' + error + '</small>' +
                            '</div>'
                        ).show();
                    }
                });
            });
        })(jQuery);
        </script>
        <?php
    }
}

// Initialize plugin
function kommo_senzey_search_init() {
    return Kommo_Senzey_Search::get_instance();
}

// Start the plugin
kommo_senzey_search_init();
