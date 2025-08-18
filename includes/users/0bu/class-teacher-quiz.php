<?php
/**
 * Teacher Quiz Functionality
 * 
 * @package Hello_Theme_Child
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class Teacher_Quiz_Handler {
    /**
     * Simple logger to theme debug log
     */
    private function log($msg, $context = array()) {
        if (!is_array($context)) {
            $context = array('value' => $context);
        }
        $line = '[TeacherQuiz] ' . $msg . (empty($context) ? '' : (' | ' . wp_json_encode($context)));
        if (function_exists('error_log')) {
            error_log($line);
        }
    }
    /**
     * Initialize the class
     */
    public function __construct() {
        // Register shortcodes
        add_shortcode('teacher_quiz_button', array($this, 'render_teacher_quiz_button'));
        add_shortcode('teacher_quiz_debug', array($this, 'render_teacher_quiz_debug'));
        
        // Add debug action (admin only)
        add_action('wp_footer', array($this, 'debug_output'), 9999);
    }
    
    /**
     * Get the latest quiz from the student's teacher
     */
    public function get_student_teacher_latest_quiz($student_id = null) {
        $this->log('get_student_teacher_latest_quiz: start');
        if (!$student_id) {
            $student_id = get_current_user_id();
        }
        
        if (!$student_id) {
            $this->log('No student ID');
            return false;
        }
        
        // Get LearnDash groups for this user
        if (!function_exists('learndash_get_users_group_ids') || !function_exists('learndash_get_groups_administrator_ids')) {
            $this->log('LearnDash group functions missing');
            return false;
        }
        $learndash_groups = learndash_get_users_group_ids($student_id);
        
        if (empty($learndash_groups)) {
            $this->log('User not in any groups', ['student_id' => $student_id]);
            return false;
        }
        
        // Find the first group with a leader
        $teacher_id = null;
        foreach ($learndash_groups as $group_id) {
            $leaders = learndash_get_groups_administrator_ids($group_id);
            if (!empty($leaders)) {
                $teacher_id = (int)$leaders[0];
                $this->log('Using leader from group', ['group_id' => $group_id, 'leader_id' => $teacher_id]);
                break;
            }
        }
        
        if (!$teacher_id) {
            $this->log('No leader found in any groups', ['groups' => $learndash_groups]);
            return false;
        }
        
        // Get the teacher's latest quiz
        $args = array(
            'post_type'      => 'sfwd-quiz',
            'posts_per_page' => 1,
            'author'         => $teacher_id,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC'
        );

        $query = new WP_Query($args);
        $this->log('Querying quizzes by leader', ['leader_id' => $teacher_id, 'found' => $query->found_posts]);
        
        if ($query->have_posts()) {
            $quiz = $query->posts[0];
            $teacher = get_userdata($teacher_id);
            
            $this->log('Quiz found', ['quiz_id' => $quiz->ID, 'title' => $quiz->post_title]);
            return array(
                'quiz_id' => $quiz->ID,
                'quiz_title' => $quiz->post_title,
                'quiz_url' => get_permalink($quiz->ID),
                'teacher_name' => $teacher ? $teacher->display_name : 'Unknown'
            );
        }

        $this->log('No quizzes found for leader', ['leader_id' => $teacher_id]);
        return false;
    }
    
    /**
     * Render the teacher quiz button
     */
    public function render_teacher_quiz_button($atts) {
        $quiz_data = $this->get_student_teacher_latest_quiz();
        
        if (!$quiz_data) {
            // For admins, show a small inline hint for debugging only
            if (current_user_can('manage_options')) {
                return '<div class="notice" style="background:#fff3cd;border:1px solid #ffeeba;color:#856404;padding:8px;border-radius:4px;">'
                    . esc_html__('Teacher quiz not found for this user. Check leader ownership of quizzes.', 'hello-theme-child')
                    . '</div>';
            }
            return '';
        }
        
        ob_start();
        ?>
        <a href="<?php echo esc_url($quiz_data['quiz_url']); ?>" class="dashboard-button teacher-quiz-button">
            <span class="button-icon">👨‍🏫</span>
            <span class="button-text"><?php _e('מבחן מורה', 'hello-theme-child'); ?></span>
        </a>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Render debug info: list quizzes by group leaders
     */
    public function render_teacher_quiz_debug($atts) {
        if (!is_user_logged_in()) {
            return '<p>Login required.</p>';
        }
        
        $student_id = get_current_user_id();
        $group_ids = function_exists('learndash_get_users_group_ids') ? learndash_get_users_group_ids($student_id) : array();
        
        if (empty($group_ids)) {
            return '<p>No LearnDash groups found for this user.</p>';
        }
        
        $out = '';
        foreach ($group_ids as $group_id) {
            $group = get_post($group_id);
            $leaders = function_exists('learndash_get_groups_administrator_ids') ? learndash_get_groups_administrator_ids($group_id) : array();
            $out .= '<h3>Group: ' . esc_html($group ? $group->post_title : ('ID ' . $group_id)) . '</h3>';
            if (empty($leaders)) {
                $out .= '<p>No leaders found for this group.</p>';
                continue;
            }
            foreach ($leaders as $leader_id) {
                $leader = get_userdata($leader_id);
                $out .= '<h4>Leader: ' . esc_html($leader ? $leader->display_name : ('ID ' . $leader_id)) . ' (ID ' . intval($leader_id) . ')</h4>';
                $args = array(
                    'post_type'      => 'sfwd-quiz',
                    'posts_per_page' => -1,
                    'author'         => $leader_id,
                    'post_status'    => 'publish',
                    'orderby'        => 'date',
                    'order'          => 'DESC'
                );
                $q = new WP_Query($args);
                if (!$q->have_posts()) {
                    $out .= '<p>No quizzes found.</p>';
                } else {
                    $out .= '<ul>';
                    foreach ($q->posts as $quiz) {
                        $out .= '<li>#' . intval($quiz->ID) . ' — ' . esc_html($quiz->post_title) . ' — <a href="' . esc_url(get_permalink($quiz->ID)) . '" target="_blank">Open</a></li>';
                    }
                    $out .= '</ul>';
                }
            }
        }
        return '<div class="teacher-quiz-debug">' . $out . '</div>';
    }

    /**
     * Debug output (HTML comments in source for admins)
     */
    public function debug_output() {
        // Only run for logged-in users
        if (!is_user_logged_in()) {
            return;
        }

        $quiz_data = $this->get_student_teacher_latest_quiz();

        // Always provide a small console trace for logged-in users
        echo '<script>\n';
        echo 'try {\n';
        echo '  console.log("[TeacherQuiz] Debug", {';
        echo '    found: ' . ( $quiz_data ? 'true' : 'false' ) . ', ';
        echo '    quiz_id: ' . ( $quiz_data && isset($quiz_data['quiz_id']) ? intval($quiz_data['quiz_id']) : 'null' ) . ', ';
        echo '    quiz_url: ' . ( $quiz_data && isset($quiz_data['quiz_url']) ? json_encode($quiz_data['quiz_url']) : 'null' ) . ' ';
        echo '  });\n';
        echo '} catch (e) {}\n';
        echo '</script>';

        // For admins, also output HTML comments and a hidden print_r block for deeper inspection
        if (current_user_can('manage_options')) {
            echo '<!-- Teacher Quiz Debug -->';
            echo '<!-- Function Exists: ' . (function_exists('learndash_get_users_group_ids') ? 'Yes' : 'No') . ' -->';
            echo '<!-- Quiz Data: ' . print_r($quiz_data, true) . ' -->';
            echo '<pre style="display:none" aria-hidden="true">';
            print_r($quiz_data);
            echo '</pre>';
        }
    }
}

// Initialize the class
function init_teacher_quiz_handler() {
    new Teacher_Quiz_Handler();
}
add_action('init', 'init_teacher_quiz_handler');
