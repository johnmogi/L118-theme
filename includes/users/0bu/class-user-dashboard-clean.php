<?php
/**
 * Clean User Dashboard Shortcode
 * 
 * @package Hello_Theme_Child
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class Clean_User_Dashboard_Shortcode {
    
    public function __construct() {
        add_shortcode('user_dashboard', array($this, 'render_dashboard'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_styles'));
    }

    /**
     * Enqueue dashboard styles
     */
    public function enqueue_styles() {
        if (is_user_logged_in()) {
            wp_enqueue_style(
                'user-dashboard-style',
                get_stylesheet_directory_uri() . '/assets/css/user-dashboard.css',
                array(),
                '1.0.0'
            );
        }
    }

    /**
     * Render the dashboard
     */
    public function render_dashboard($atts) {
        if (!is_user_logged_in()) {
            return '<p>' . __('Please log in to view your dashboard.', 'hello-theme-child') . '</p>';
        }

        // Default attributes
        $atts = shortcode_atts(array(
            'show_practice' => 'true',
            'show_teacher_quiz' => 'true',
            'show_real_test' => 'true',
            'practice_url' => '#',
            'real_test_url' => '#',
            'welcome_text' => 'שלום, %s!'
        ), $atts, 'user_dashboard');

        $current_user = wp_get_current_user();
        $user_name = $current_user->display_name;
        $welcome_text = sprintf($atts['welcome_text'], $user_name);

        ob_start();
        ?>
        <div class="user-dashboard-container">
            <div class="dashboard-header">
                <h2><?php echo esc_html($welcome_text); ?></h2>
            </div>
            
            <div class="dashboard-content">
                <div class="dashboard-buttons">
                    <?php if ($atts['show_practice'] === 'true') : ?>
                        <a href="<?php echo esc_url($atts['practice_url']); ?>" class="dashboard-button practice-button">
                            <span class="button-icon">📝</span>
                            <span class="button-text"><?php _e('תרגול', 'hello-theme-child'); ?></span>
                        </a>
                    <?php endif; ?>
                    
                    <?php if ($atts['show_teacher_quiz'] === 'true') : ?>
                        <?php echo do_shortcode('[teacher_quiz_button]'); ?>
                    <?php endif; ?>
                    
                    <?php if ($atts['show_real_test'] === 'true') : ?>
                        <a href="<?php echo esc_url($atts['real_test_url']); ?>" class="dashboard-button real-test-button">
                            <span class="button-icon">📊</span>
                            <span class="button-text"><?php _e('מבחן אמיתי', 'hello-theme-child'); ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="dashboard-footer">
                <a href="<?php echo wp_logout_url(home_url()); ?>" class="logout-button">
                    <?php _e('התנתק', 'hello-theme-child'); ?>
                </a>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

// Initialize the clean dashboard
new Clean_User_Dashboard_Shortcode();
