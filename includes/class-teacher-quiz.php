<?php
/**
 * Teacher Quiz Functionality
 * 
 * Handles the display of teacher quizzes to students in their groups
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Debug: Log when this file is loaded
error_log('TEACHER QUIZ FILE LOADED: ' . __FILE__);

/**
 * Get the latest quiz from a teacher for the current student
 */
function get_student_teacher_latest_quiz() {
    if (!is_user_logged_in()) {
        error_log('TEACHER QUIZ DEBUG: User not logged in');
        return false;
    }
    
    $student_id = get_current_user_id();
    global $wpdb;
    
    error_log('TEACHER QUIZ DEBUG: Student ID = ' . $student_id);
    
    // Get teacher ID using LearnDash groups
    $learndash_groups = learndash_get_users_group_ids($student_id);
    $teacher_id = null;
    
    error_log('TEACHER QUIZ DEBUG: LearnDash groups = ' . print_r($learndash_groups, true));
    
    if (!empty($learndash_groups)) {
        // Get group leaders first (preferred method)
        foreach ($learndash_groups as $group_id) {
            $leaders = learndash_get_groups_administrator_ids($group_id);
            if (!empty($leaders)) {
                $teacher_id = (int)$leaders[0]; // Return first leader found
                error_log('TEACHER QUIZ DEBUG: Found group leader ID = ' . $teacher_id);
                break;
            }
        }
        
        // If no group leaders, fall back to group authors
        if (!$teacher_id) {
            foreach ($learndash_groups as $group_id) {
                $group = get_post($group_id);
                if ($group && $group->post_author && $group->post_author != 1) {
                    // Skip admin user (ID 1), prefer actual teachers
                    $teacher_id = (int)$group->post_author;
                    error_log('TEACHER QUIZ DEBUG: Found group author ID = ' . $teacher_id);
                    break;
                }
            }
        }
        
        // Last resort: return any group author (including admin)
        if (!$teacher_id) {
            foreach ($learndash_groups as $group_id) {
                $group = get_post($group_id);
                if ($group && $group->post_author) {
                    $teacher_id = (int)$group->post_author;
                    error_log('TEACHER QUIZ DEBUG: Found any group author ID = ' . $teacher_id);
                    break;
                }
            }
        }
    }
    
    if (!$teacher_id) {
        error_log('TEACHER QUIZ DEBUG: No teacher found for student');
        return false;
    }
    
    error_log('TEACHER QUIZ DEBUG: Final teacher ID = ' . $teacher_id);
    
    // Get the teacher's latest quiz
    $args = array(
        'post_type'      => 'sfwd-quiz',
        'posts_per_page' => 1,
        'author'         => $teacher_id,
        'post_status'    => 'publish',
        'orderby'        => 'date',
        'order'          => 'DESC'
    );

    error_log('TEACHER QUIZ DEBUG: Quiz query args = ' . print_r($args, true));
    
    $query = new WP_Query($args);
    
    error_log('TEACHER QUIZ DEBUG: Found ' . $query->found_posts . ' quizzes');
    
    if ($query->have_posts()) {
        $quiz = $query->posts[0];
        $teacher = get_userdata($teacher_id);
        
        $result = array(
            'quiz_id' => $quiz->ID,
            'quiz_title' => $quiz->post_title,
            'quiz_url' => get_permalink($quiz->ID),
            'teacher_name' => $teacher ? $teacher->display_name : 'Unknown'
        );
        
        error_log('TEACHER QUIZ DEBUG: Returning quiz data = ' . print_r($result, true));
        return $result;
    }

    error_log('TEACHER QUIZ DEBUG: No quizzes found');
    return false;
}

/**
 * Shortcode to display teacher quiz button
 */
function teacher_quiz_button_shortcode($atts) {
    // Always return visible debug for now to test if shortcode is being called
    $debug_info = 'SHORTCODE EXECUTED - User ID: ' . get_current_user_id();
    
    $quiz_data = get_student_teacher_latest_quiz();
    
    // Debug logging
    error_log('=== TEACHER QUIZ BUTTON DEBUG ===');
    error_log('Quiz data: ' . print_r($quiz_data, true));
    error_log('Current user ID: ' . get_current_user_id());
    error_log('Is user logged in: ' . (is_user_logged_in() ? 'Yes' : 'No'));
    
    if (!$quiz_data) {
        error_log('No quiz data found - returning empty string');
        // Return debug info for testing
        return '<div style="background: orange; color: black; padding: 5px; margin: 5px;">' . $debug_info . ' - NO QUIZ DATA</div>';
    }

    error_log('Rendering button with URL: ' . $quiz_data['quiz_url']);
    
    ob_start();
    ?>
    <a href="<?php echo esc_url($quiz_data['quiz_url']); ?>" class="dashboard-button teacher-quiz-button">
        <span class="button-icon">👨‍🏫</span>
        <span class="button-text"><?php _e('מבחן מורה', 'hello-theme-child'); ?></span>
    </a>
    <?php
    $output = ob_get_clean();
    
    error_log('Button HTML output: ' . $output);
    error_log('=== END TEACHER QUIZ BUTTON DEBUG ===');
    
    return $output;
}

// Shortcode registration moved to functions.php to avoid loading conflicts
// add_shortcode('teacher_quiz_button', 'teacher_quiz_button_shortcode');

// Test shortcode to verify shortcode system is working
add_shortcode('test_shortcode', function() {
    return '<div style="background: green; color: white; padding: 10px;">TEST SHORTCODE WORKS</div>';
});

// Debug shortcode to test the function directly
add_shortcode('debug_teacher_quiz', function() {
    if (!current_user_can('manage_options')) {
        return 'Access denied';
    }
    
    $quiz_data = get_student_teacher_latest_quiz();
    
    ob_start();
    echo '<div style="background: #f0f0f0; padding: 10px; margin: 10px; border: 1px solid #ccc;">';
    echo '<h3>Debug Teacher Quiz Data</h3>';
    echo '<p><strong>Current User ID:</strong> ' . get_current_user_id() . '</p>';
    echo '<p><strong>Is Logged In:</strong> ' . (is_user_logged_in() ? 'Yes' : 'No') . '</p>';
    
    if ($quiz_data) {
        echo '<p><strong>Quiz Found:</strong> Yes</p>';
        echo '<p><strong>Quiz ID:</strong> ' . $quiz_data['quiz_id'] . '</p>';
        echo '<p><strong>Quiz Title:</strong> ' . $quiz_data['quiz_title'] . '</p>';
        echo '<p><strong>Quiz URL:</strong> ' . $quiz_data['quiz_url'] . '</p>';
        echo '<p><strong>Teacher Name:</strong> ' . $quiz_data['teacher_name'] . '</p>';
    } else {
        echo '<p><strong>Quiz Found:</strong> No</p>';
    }
    
    echo '<p><strong>Button Output:</strong></p>';
    echo '<div>' . teacher_quiz_button_shortcode([]) . '</div>';
    echo '</div>';
    
    return ob_get_clean();
});
