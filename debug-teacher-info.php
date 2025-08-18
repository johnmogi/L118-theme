<?php
/**
 * Debug Script for Teacher-Student Relationship
 * 
 * Usage: Add ?user_id=123 to view info for a specific user
 * Example: /wp-content/themes/hello-theme-child-master/debug-teacher-info.php?user_id=123
 */

// Load WordPress core
require_once('../../../wp-load.php');

// Only allow admins to access this page
if (!current_user_can('manage_options')) {
    wp_die('Access denied - admin only');
}

// Get user ID from URL parameter or current user
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : get_current_user_id();
$user = get_user_by('id', $user_id);

if (!$user) {
    wp_die('User not found');
}

// Get database connection
global $wpdb;

// 1. Get student's class
$class_query = $wpdb->get_row($wpdb->prepare(
    "SELECT sc.* 
     FROM {$wpdb->prefix}school_students ss
     JOIN {$wpdb->prefix}school_classes sc ON ss.class_id = sc.id
     WHERE ss.wp_user_id = %d",
    $user_id
));

// Debug: Show actual table names being queried
$tables_exist = $wpdb->get_results("SHOW TABLES LIKE '{$wpdb->prefix}school_%'");

// Get all students
$all_students = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}school_students ORDER BY id LIMIT 20");

// Get student classes
$student_classes = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}school_student_classes WHERE user_id = $user_id");

// Get LearnDash groups for this user
$learndash_groups = learndash_get_users_group_ids($user_id);
$group_details = [];
$group_leaders = [];

if (!empty($learndash_groups)) {
    foreach ($learndash_groups as $group_id) {
        $group = get_post($group_id);
        if ($group) {
            $group_details[] = [
                'id' => $group_id,
                'title' => $group->post_title,
                'author' => $group->post_author
            ];
            
            // Get group leaders
            $leaders = learndash_get_groups_administrator_ids($group_id);
            if (!empty($leaders)) {
                foreach ($leaders as $leader_id) {
                    $leader = get_user_by('id', $leader_id);
                    if ($leader) {
                        $group_leaders[] = [
                            'group_id' => $group_id,
                            'group_title' => $group->post_title,
                            'leader_id' => $leader_id,
                            'leader_name' => $leader->display_name,
                            'leader_email' => $leader->user_email
                        ];
                    }
                }
            }
        }
    }
}

// 2. Get teacher info using the updated logic
$teacher_id = null;
if ($class_query) {
    $teacher_id = $class_query->teacher_id;
}

// Test the new LearnDash-based teacher detection
$learndash_teacher_id = null;
if (!empty($learndash_groups)) {
    // Get group leaders first (preferred method)
    foreach ($learndash_groups as $group_id) {
        $leaders = learndash_get_groups_administrator_ids($group_id);
        if (!empty($leaders)) {
            $learndash_teacher_id = (int)$leaders[0]; // Return first leader found
            break;
        }
    }
    
    // If no group leaders, fall back to group authors
    if (!$learndash_teacher_id) {
        foreach ($learndash_groups as $group_id) {
            $group = get_post($group_id);
            if ($group && $group->post_author && $group->post_author != 1) {
                // Skip admin user (ID 1), prefer actual teachers
                $learndash_teacher_id = (int)$group->post_author;
                break;
            }
        }
    }
    
    // Last resort: return any group author (including admin)
    if (!$learndash_teacher_id) {
        foreach ($learndash_groups as $group_id) {
            $group = get_post($group_id);
            if ($group && $group->post_author) {
                $learndash_teacher_id = (int)$group->post_author;
                break;
            }
        }
    }
}

// 3. Get teacher's quizzes
$quizzes = [];
if ($teacher_id) {
    $quizzes = get_posts([
        'post_type' => 'sfwd-quiz',
        'author' => $teacher_id,
        'posts_per_page' => -1,
        'orderby' => 'date',
        'order' => 'DESC'
    ]);
}

// Output the information
?>
<!DOCTYPE html>
<html>
<head>
    <title>Teacher-Student Debug Info</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; margin: 20px; }
        .debug-container { max-width: 1000px; margin: 0 auto; }
        .section { margin-bottom: 30px; padding: 15px; border: 1px solid #ddd; border-radius: 5px; }
        h2 { color: #23282d; border-bottom: 1px solid #eee; padding-bottom: 10px; }
        pre { background: #f5f5f5; padding: 15px; border-radius: 3px; overflow-x: auto; }
        .success { color: #46b450; }
        .warning { color: #ffb900; }
        .error { color: #dc3232; }
    </style>
</head>
<body>
    <div class="debug-container">
        <h2>Teacher-Student Relationship Debug</h2>

        <h3>Current User (ID: <?php echo $user_id; ?>)</h3>
        <div class="section">
            <h2>Current User</h2>
            <pre><?php 
                echo "ID: " . esc_html($user->ID) . "\n";
                echo "Username: " . esc_html($user->user_login) . "\n";
                echo "Display Name: " . esc_html($user->display_name) . "\n";
                echo "Email: " . esc_html($user->user_email) . "\n";
                echo "Roles: " . implode(', ', $user->roles) . "\n";
            ?></pre>
        </div>

        <div class="section">
            <h2>School Class Information</h2>
            <?php if ($class_query) : ?>
                <pre><?php print_r($class_query); ?></pre>
                <p class="success">✓ Student is in class: <?php echo esc_html($class_query->name); ?></p>
            <?php else : ?>
                <p class="error">✗ No class found for this student in school_students table.</p>
            <?php endif; ?>
        </div>

        <div class="section">
            <h2>Teacher Information</h2>
            <?php if ($teacher_id) : 
                $teacher = get_userdata($teacher_id);
                if ($teacher) : ?>
                    <pre><?php 
                        echo "ID: " . esc_html($teacher->ID) . "\n";
                        echo "Name: " . esc_html($teacher->display_name) . "\n";
                        echo "Email: " . esc_html($teacher->user_email) . "\n";
                        echo "Roles: " . implode(', ', $teacher->roles) . "\n";
                    ?></pre>
                <?php else : ?>
                    <p class="error">✗ Teacher user not found (ID: <?php echo esc_html($teacher_id); ?>)</p>
                <?php endif; ?>
            <?php else : ?>
                <p class="error">✗ No teacher assigned to this student's class.</p>
            <?php endif; ?>
        </div>

        <div class="section">
            <h2>Teacher's Quizzes</h2>
            <?php if ($teacher_id && !empty($quizzes)) : ?>
                <p>Found <?php echo count($quizzes); ?> quizzes by this teacher:</p>
                <ul>
                    <?php foreach ($quizzes as $quiz) : ?>
                        <li>
                            <strong><?php echo esc_html($quiz->post_title); ?></strong> 
                            (ID: <?php echo esc_html($quiz->ID); ?>)
                            - <a href="<?php echo get_permalink($quiz->ID); ?>" target="_blank">View</a>
                            - <a href="/wp-admin/post.php?post=<?php echo esc_attr($quiz->ID); ?>&action=edit" target="_blank">Edit</a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php elseif ($teacher_id) : ?>
                <p class="warning">ℹ No quizzes found for this teacher.</p>
            <?php else : ?>
                <p class="warning">ℹ No teacher assigned, cannot check for quizzes.</p>
            <?php endif; ?>
        </div>

        <div class="section">
            <h2>Database Queries</h2>
            <h3>Database Tables Check:</h3>
            <pre>Tables with prefix '<?php echo $wpdb->prefix; ?>school_':
<?php 
if (empty($tables_exist)) {
    echo "No school_* tables found with prefix '{$wpdb->prefix}'. Available tables:\n";
    $all_tables = $wpdb->get_col("SHOW TABLES");
    echo implode("\n", $all_tables);
} else {
    foreach ($tables_exist as $table) {
        echo current((array)$table) . "\n";
    }
}
?></pre>

            <h3>Student Records (First 20):</h3>
            <pre><?php 
if (!empty($all_students)) {
    foreach ($all_students as $student) {
        echo "ID: {$student->id}, User ID: {$student->wp_user_id}, Class ID: {$student->class_id}\n";
    }
} else {
    echo "No students found in the database.\n";
}
?></pre>

            <h3>Student's Class Assignments:</h3>
            <pre><?php 
if (!empty($student_classes)) {
    foreach ($student_classes as $class) {
        echo "ID: {$class->id}, User ID: {$class->user_id}, Class ID: {$class->class_id}\n";
    }
} else {
    echo "No class assignments found for user ID: $user_id\n";
}
?></pre>

            <h3>LearnDash Groups:</h3>
            <pre><?php 
if (!empty($group_details)) {
    foreach ($group_details as $group) {
        echo "Group ID: {$group['id']}, Title: {$group['title']}, Author: {$group['author']}\n";
    }
} else {
    echo "No LearnDash groups found for user ID: $user_id\n";
}
?></pre>

            <h3>Group Leaders (Teachers):</h3>
            <pre><?php 
if (!empty($group_leaders)) {
    foreach ($group_leaders as $leader) {
        echo "Group: {$leader['group_title']} (ID: {$leader['group_id']})\n";
        echo "Leader: {$leader['leader_name']} (ID: {$leader['leader_id']}, Email: {$leader['leader_email']})\n\n";
    }
} else {
    echo "No group leaders found for this user's groups.\n";
}
?></pre>

            <h3>New Teacher Detection Logic Result:</h3>
            <pre><?php 
if ($learndash_teacher_id) {
    $detected_teacher = get_user_by('id', $learndash_teacher_id);
    if ($detected_teacher) {
        echo "✓ Teacher detected: {$detected_teacher->display_name} (ID: {$learndash_teacher_id})\n";
        echo "Email: {$detected_teacher->user_email}\n";
        
        // Get quizzes for this teacher
        $teacher_quizzes = get_posts([
            'post_type' => 'sfwd-quiz',
            'author' => $learndash_teacher_id,
            'posts_per_page' => 5,
            'post_status' => 'publish',
            'orderby' => 'date',
            'order' => 'DESC'
        ]);
        
        echo "\nQuizzes found: " . count($teacher_quizzes) . "\n";
        if (!empty($teacher_quizzes)) {
            foreach ($teacher_quizzes as $quiz) {
                echo "- {$quiz->post_title} (ID: {$quiz->ID})\n";
            }
        }
    }
} else {
    echo "✗ No teacher detected using new logic\n";
}
?></pre>

            <h3>Student's Class Query:</h3>
            <pre>SELECT sc.* 
FROM <?php echo $wpdb->prefix; ?>school_students ss
JOIN <?php echo $wpdb->prefix; ?>school_classes sc ON ss.class_id = sc.id
WHERE ss.wp_user_id = <?php echo (int)$user_id; ?>;</pre>

            <h3>Teacher's Quizzes Query:</h3>
            <pre>SELECT * FROM <?php echo $wpdb->posts; ?> 
WHERE post_type = 'sfwd-quiz' 
AND post_author = <?php echo $teacher_id ? (int)$teacher_id : 'TEACHER_ID'; ?> 
AND post_status = 'publish'
ORDER BY post_date DESC;</pre>
        </div>
    </div>
</body>
</html>
