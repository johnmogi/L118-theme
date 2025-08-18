<?php
/**
 * User Dashboard Shortcode
 * 
 * @package Hello_Theme_Child
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class User_Dashboard_Shortcode {
    /**
     * Default shortcode attributes
     *
     * @var array
     */
    private $defaults = array(
        'vehicle_type' => 'default', // Options: default, private, truck, motorcycle
        'show_practice' => 'true',
        'show_real_test' => 'true',
        'show_teacher_quizzes' => 'true',
        'show_study_materials' => 'true',
        'show_topic_tests' => 'true',
        'show_stats' => 'true',
        'practice_url' => '#',
        'real_test_url' => '#',
        'study_materials_url' => '#',
        'topic_tests_url' => '#',
        'account_url' => '#',
        'stats_url' => '#',
        'welcome_text' => 'שלום, %s!', // %s will be replaced with user's name
        'track_name' => 'חינוך תעבורתי',
        'show_logout' => 'true',
        'teacher_quiz_limit' => '5'
    );

    /**
     * Vehicle type labels
     *
     * @var array
     */
    private $vehicle_types = array(
        'default' => 'שינוי נושא לימוד',
        'private' => 'רכב פרטי',
        'truck' => 'משאית',
        'motorcycle' => 'אפנוע או קורקינט'
    );

    /**
     * Constructor
     */
    public function __construct() {
        add_shortcode('user_dashboard', array($this, 'render_dashboard'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_styles'));
    }

    /**
     * Enqueue styles
     */
    public function enqueue_styles() {
        global $post;
        
        // Check if we're on a page with the shortcode or on a single course page
        $should_enqueue = false;
        
        if (is_singular() && $post) {
            $should_enqueue = has_shortcode($post->post_content, 'user_dashboard') || 
                            (function_exists('sfwd_lms_has_access') && 'sfwd-courses' === $post->post_type);
        }
        
        if ($should_enqueue) {
            wp_enqueue_style(
                'user-dashboard-style',
                get_stylesheet_directory_uri() . '/assets/css/user-dashboard.css',
                array(),
                filemtime(get_stylesheet_directory() . '/assets/css/user-dashboard.css')
            );
        }
    }

    /**
     * Get current user's full name
     */
    private function get_user_full_name() {
        $current_user = wp_get_current_user();
        $name = trim($current_user->first_name . ' ' . $current_user->last_name);
        return !empty($name) ? $name : $current_user->display_name;
    }

    /**
     * Get vehicle type text
     *
     * @param string $type Vehicle type key
     * @return string Vehicle type label
     */
    private function get_vehicle_type_text($type) {
        return isset($this->vehicle_types[$type]) ? $this->vehicle_types[$type] : $this->vehicle_types['default'];
    }

    /**
     * Get user's LearnDash course access expiration information
     *
     * @return array|false Array with expiration info or false if no access found
     */
    private function get_user_course_access_info() {
        if (!is_user_logged_in()) {
            return false;
        }

        $current_user = wp_get_current_user();
        $user_id = $current_user->ID;
        $user_meta = get_user_meta($user_id);
        $access_info = [];
        $earliest_expiration = null;
        $has_permanent_access = false;

        // Check for course access expiration dates from our WC LearnDash Access Manager
        foreach ($user_meta as $key => $value) {
            if (preg_match('/^course_(\d+)_access_expires$/', $key, $matches)) {
                $course_id = $matches[1];
                $expires_timestamp = $value[0];
                $course_title = get_the_title($course_id);
                
                if ($expires_timestamp && $expires_timestamp > 0) {
                    $access_info[] = [
                        'course_id' => $course_id,
                        'course_title' => $course_title,
                        'expires' => $expires_timestamp,
                        'expires_formatted' => date('d/m/Y H:i', $expires_timestamp),
                        'is_expired' => $expires_timestamp < current_time('timestamp'),
                        'days_remaining' => ceil(($expires_timestamp - current_time('timestamp')) / DAY_IN_SECONDS)
                    ];
                    
                    // Track earliest expiration for summary display
                    if ($earliest_expiration === null || $expires_timestamp < $earliest_expiration) {
                        $earliest_expiration = $expires_timestamp;
                    }
                } else {
                    // Course has permanent access
                    $has_permanent_access = true;
                    $access_info[] = [
                        'course_id' => $course_id,
                        'course_title' => $course_title,
                        'expires' => 0,
                        'expires_formatted' => 'ללא תפוגה',
                        'is_expired' => false,
                        'days_remaining' => 999999
                    ];
                }
            }
        }

        if (empty($access_info)) {
            return false;
        }

        // Prepare summary information
        $summary = [];
        if ($has_permanent_access && $earliest_expiration === null) {
            $summary['status'] = 'permanent';
            $summary['text'] = 'גישה קבועה';
            $summary['icon'] = '♾️';
            $summary['class'] = 'permanent-access';
        } elseif ($earliest_expiration && $earliest_expiration > current_time('timestamp')) {
            $days_remaining = ceil(($earliest_expiration - current_time('timestamp')) / DAY_IN_SECONDS);
            $summary['status'] = 'active';
            $summary['text'] = 'מנוי עד ' . date('d/m/Y', $earliest_expiration);
            $summary['icon'] = '⏰';
            $summary['class'] = 'active-subscription';
            $summary['days_remaining'] = $days_remaining;
            
            if ($days_remaining <= 7) {
                $summary['class'] = 'expiring-soon';
                $summary['icon'] = '⚠️';
            }
        } else {
            $summary['status'] = 'expired';
            $summary['text'] = 'המנוי פג תוקף';
            $summary['icon'] = '❌';
            $summary['class'] = 'expired-subscription';
        }

        return [
            'courses' => $access_info,
            'summary' => $summary,
            'has_access' => !empty($access_info)
        ];
    }

    /**
     * Get current date in format dd/mm/yyyy
     */
    private function get_current_date() {
        return date('d/m/Y');
    }

    /**
     * Get the teacher ID assigned to current student
     *
     * @return int|false Teacher ID or false if not found
     */
    private function get_student_teacher_id() {
        if (!is_user_logged_in()) {
            return false;
        }

        $current_user_id = get_current_user_id();
        
        // Get LearnDash groups for this user
        $learndash_groups = learndash_get_users_group_ids($current_user_id);
        
        if (empty($learndash_groups)) {
            return false;
        }
        
        // Get group leaders first (preferred method)
        foreach ($learndash_groups as $group_id) {
            $leaders = learndash_get_groups_administrator_ids($group_id);
            if (!empty($leaders)) {
                return (int)$leaders[0]; // Return first leader found
            }
        }
        
        // If no group leaders, fall back to group authors
        foreach ($learndash_groups as $group_id) {
            $group = get_post($group_id);
            if ($group && $group->post_author && $group->post_author != 1) {
                // Skip admin user (ID 1), prefer actual teachers
                return (int)$group->post_author;
            }
        }
        
        // Last resort: return any group author (including admin)
        foreach ($learndash_groups as $group_id) {
            $group = get_post($group_id);
            if ($group && $group->post_author) {
                return (int)$group->post_author;
            }
        }

        return false;
    }

    /**
     * Get quizzes created by a specific teacher
     *
     * @param int $teacher_id Teacher user ID
     * @param int $limit Number of quizzes to retrieve
     * @return array Quiz information
     */
    private function get_teacher_quizzes($teacher_id, $limit = 5) {
        // Ensure we have a valid teacher ID
        if (empty($teacher_id)) {
            error_log('Error: Empty teacher ID provided to get_teacher_quizzes');
            return array();
        }

        // Log the teacher ID being queried
        error_log('=== GET_TEACHER_QUIZZES START ===');
        error_log('Teacher ID: ' . $teacher_id);
        
        // First, check if the teacher exists
        $teacher = get_userdata($teacher_id);
        if (!$teacher) {
            error_log('Error: Teacher with ID ' . $teacher_id . ' not found');
            return array();
        }
        
        error_log('Teacher found: ' . $teacher->user_login . ' (' . $teacher->user_email . ')');
        
        $args = array(
            'post_type'      => 'sfwd-quiz',
            'posts_per_page' => intval($limit),
            'author'         => $teacher_id,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC'
        );
        
        error_log('Query args: ' . print_r($args, true));

        // Execute the query
        $query = new WP_Query($args);
        $quizzes = $query->posts;
        
        error_log('Found ' . count($quizzes) . ' quizzes for teacher ' . $teacher_id);
        
        // Add quiz metadata
        $formatted_quizzes = array();
        foreach ($quizzes as $quiz) {
            $quiz_data = new stdClass();
            $quiz_data->ID = $quiz->ID;
            $quiz_data->post_title = $quiz->post_title;
            $quiz_data->quiz_url = get_permalink($quiz->ID);
            $quiz_data->quiz_date = get_the_date('d/m/Y', $quiz->ID);
            
            error_log('Quiz found - ID: ' . $quiz_data->ID . 
                     ', Title: ' . $quiz_data->post_title . 
                     ', URL: ' . $quiz_data->quiz_url);
                     
            $formatted_quizzes[] = $quiz_data;
        }
        
        error_log('=== GET_TEACHER_QUIZZES END ===');
        return $formatted_quizzes;
    }

    /**
     * Get teacher's name
     *
     * @param int $teacher_id Teacher user ID
     * @return string Teacher's display name
     */
    private function get_teacher_name($teacher_id) {
        $teacher = get_userdata($teacher_id);
        return $teacher ? $teacher->display_name : '';
    }
    
    /**
     * Render the dashboard HTML
     *
     * @param array $atts Shortcode attributes
     * @return string Dashboard HTML
     */
    public function render_dashboard($atts) {
        if (!is_user_logged_in()) {
            return '<p>' . __('Please log in to view your dashboard.', 'hello-theme-child') . '</p>';
        }

        // Merge with defaults
        $atts = shortcode_atts($this->defaults, $atts, 'user_dashboard');
        
        // Get teacher quiz button if enabled
        $teacher_quiz_button = '';
        if ($atts['show_teacher_quizzes'] === 'true') {
            $teacher_quiz_button = do_shortcode('[teacher_quiz_button]');
        }

        // Get user info
        $current_user = wp_get_current_user();
        $user_name = $current_user->display_name;
        $welcome_text = sprintf($atts['welcome_text'], $user_name);
        
        // Get course access info
        $access_info = $this->get_user_course_access_info();
        $expiry_info = '';
        
        if ($access_info) {
            $expiry_date = date_i18n(get_option('date_format'), $access_info['expires']);
            $expiry_info = sprintf(
                '<div class="access-info">%s: %s</div>',
                __('Access expires on', 'hello-theme-child'),
                $expiry_date
            );
        }

        ob_start();
        ?>
        <div class="user-dashboard-container">
            <div class="dashboard-header">
                <h2><?php echo esc_html($welcome_text); ?></h2>
                <?php echo $expiry_info; ?>
            </div>
            
            <div class="dashboard-content">
                <div class="dashboard-section">
                    <h3><?php echo esc_html($atts['track_name']); ?></h3>
                    <div class="dashboard-buttons">
                        <a href="<?php echo esc_url($atts['practice_url']); ?>" class="dashboard-button practice-button">
                            <span class="button-icon">📝</span>
                            <span class="button-text"><?php _e('תרגול', 'hello-theme-child'); ?></span>
                        </a>
                        
                        <?php if ($atts['show_teacher_quizzes'] === 'true' && !empty($teacher_quiz_button)) : ?>
                            <?php echo $teacher_quiz_button; ?>
                        <?php endif; ?>
                        
                        <?php if ($atts['show_real_test'] === 'true') : ?>
                        <a href="<?php echo esc_url($atts['real_test_url']); ?>" class="dashboard-button real-test-button">
                            <span class="button-icon">📊</span>
                            <span class="button-text"><?php _e('מבחן אמיתי', 'hello-theme-child'); ?></span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="dashboard-section">
                    <div class="column-header">
                        <h3><?php _e('שאלות מהמאגר לפי נושאים', 'hello-theme-child'); ?></h3>
                    </div>
                    <div class="button-group">
                        <?php if ($atts['show_study_materials'] === 'true') : ?>
                        <a href="<?php echo esc_url($atts['study_materials_url']); ?>" class="dashboard-button study-materials-button">
                            <span class="button-text"><?php _e('חומר לימוד לפי נושאים', 'hello-theme-child'); ?></span>
                            <span class="button-icon">📚</span>
                        </a>
                        <?php endif; ?>
                        
                        <?php if ($atts['show_topic_tests'] === 'true') : ?>
                        <a href="<?php echo esc_url($atts['topic_tests_url']); ?>" class="dashboard-button topic-tests-button">
                            <span class="button-text"><?php _e('מבחנים לפי נושאים', 'hello-theme-child'); ?></span>
                            <span class="button-icon">📝</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                
                <?php if ($atts['show_stats'] === 'true') : ?>
                <div class="dashboard-section">
                    <a href="<?php echo esc_url($atts['stats_url']); ?>" class="dashboard-button stats-button">
                        <span class="button-icon">📊</span>
                        <span class="button-text"><?php _e('סטטיסטיקות', 'hello-theme-child'); ?></span>
                    </a>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if ($atts['show_logout'] === 'true') : ?>
            <div class="dashboard-footer">
                <p>בהצלחה בלימוד ובתרגול!</p>
                <a href="<?php echo wp_logout_url(home_url()); ?>" class="logout-button">
                    <?php _e('התנתק', 'hello-theme-child'); ?>
                </a>
            </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

// Initialize the shortcode
new User_Dashboard_Shortcode();
