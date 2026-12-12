<?php
/**
 * Tests for REST comment protection on protected CPTs.
 *
 * @package Decker
 */

class DeckerRestCommentProtectionTest extends Decker_Test_Base {

    private $server;
    private $task_id;
    private $public_post_id;
    private $kb_post_id;
    private $task_comment_id;
    private $public_comment_id;
    private $kb_comment_id;
    private $page_id;
    private $page_comment_id;
    private $admin_id;

    public function set_up(): void {
        parent::set_up();

        // Allow anonymous comments so our protection can trigger before core blocks.
        update_option( 'comment_registration', 0 );
        update_option( 'require_name_email', 1 );

        // Initialize REST server and register routes.
        global $wp_rest_server;
        $this->server = $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );
        do_action( 'init' );

        // Create admin and authenticate to use factories requiring caps.
        $this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
        wp_set_current_user( $this->admin_id );

        // Create required board and a protected CPT post (decker_task) via factories.
        $board_id = self::factory()->board->create( array(
            'name'  => 'Board REST Test',
            'color' => '#0099ff',
        ) );

        $this->task_id = self::factory()->task->create( array(
            'post_title'  => 'Protected Task',
            'board'       => $board_id,
            'stack'       => 'to-do',
            // Author/responsable default to current user if omitted.
        ) );

        // Create a normal public post and a page.
        $this->public_post_id = self::factory()->post->create( array(
            'post_type'   => 'post',
            'post_status' => 'publish',
            'post_title'  => 'Public Post',
            'comment_status' => 'open',
        ) );

        $this->kb_post_id = self::factory()->post->create( array(
            'post_type'      => 'decker_kb',
            'post_status'    => 'publish',
            'post_title'     => 'Protected KB Article',
            'comment_status' => 'open',
        ) );

        $this->page_id = self::factory()->post->create( array(
            'post_type'   => 'page',
            'post_status' => 'publish',
            'post_title'  => 'Public Page',
            'comment_status' => 'open',
        ) );

        // Add one comment on each post.
        $this->task_comment_id = self::factory()->comment->create( array(
            'comment_post_ID' => $this->task_id,
            'comment_content' => 'Comment on protected task',
        ) );

        $this->public_comment_id = self::factory()->comment->create( array(
            'comment_post_ID' => $this->public_post_id,
            'comment_content' => 'Comment on public post',
        ) );

        $this->kb_comment_id = self::factory()->comment->create( array(
            'comment_post_ID' => $this->kb_post_id,
            'comment_content' => 'Comment on protected KB article',
        ) );

        $this->page_comment_id = self::factory()->comment->create( array(
            'comment_post_ID' => $this->page_id,
            'comment_content' => 'Comment on public page',
        ) );

        // Now make requests unauthenticated.
        wp_set_current_user( 0 );

        // Allow anonymous comments over REST for creation checks.
        add_filter( 'rest_allow_anonymous_comments', '__return_true' );
    }

    public function tear_down(): void {
        // Ensure unauthenticated before deletions.
        wp_set_current_user( 0 );
        if ( $this->task_comment_id ) {
            wp_delete_comment( $this->task_comment_id, true );
        }
        if ( $this->public_comment_id ) {
            wp_delete_comment( $this->public_comment_id, true );
        }
        if ( $this->kb_comment_id ) {
            wp_delete_comment( $this->kb_comment_id, true );
        }
        if ( $this->page_comment_id ) {
            wp_delete_comment( $this->page_comment_id, true );
        }
        if ( $this->task_id ) {
            wp_delete_post( $this->task_id, true );
        }
        if ( $this->public_post_id ) {
            wp_delete_post( $this->public_post_id, true );
        }
        if ( $this->kb_post_id ) {
            wp_delete_post( $this->kb_post_id, true );
        }
        if ( $this->page_id ) {
            wp_delete_post( $this->page_id, true );
        }
        if ( $this->admin_id ) {
            wp_delete_user( $this->admin_id );
        }

        parent::tear_down();
    }

    /**
     * Public posts: unauthenticated users can list and fetch comments.
     */
    public function test_public_post_comments_accessible() {
        // Collection should include public post comment.
        $request  = new WP_REST_Request( 'GET', '/wp/v2/comments' );
        $response = $this->server->dispatch( $request );
        $this->assertEquals( 200, $response->get_status() );
        $ids = wp_list_pluck( $response->get_data(), 'id' );
        $this->assertContains( $this->public_comment_id, $ids );

        // Single GET should be allowed.
        $get = new WP_REST_Request( 'GET', '/wp/v2/comments/' . $this->public_comment_id );
        $resp = $this->server->dispatch( $get );
        $this->assertEquals( 200, $resp->get_status() );
        $this->assertEquals( $this->public_comment_id, $resp->get_data()['id'] );

        // Anonymous create should succeed with allowed filter.
        $create = new WP_REST_Request( 'POST', '/wp/v2/comments' );
        $create->set_param( 'post', $this->public_post_id );
        $create->set_param( 'content', 'Anon on post' );
        $create->set_param( 'author_name', 'Anónimo' );
        $create->set_param( 'author_email', 'anon@example.com' );
        $resp = $this->server->dispatch( $create );
        $this->assertEquals( 201, $resp->get_status() );
        // Cleanup created comment.
        $new_id = $resp->get_data()['id'];
        wp_delete_comment( $new_id, true );
    }

    /**
     * Pages: unauthenticated users can list and fetch comments.
     */
    public function test_public_page_comments_accessible() {
        // Collection should include page comment.
        $request  = new WP_REST_Request( 'GET', '/wp/v2/comments' );
        $response = $this->server->dispatch( $request );
        $this->assertEquals( 200, $response->get_status() );
        $ids = wp_list_pluck( $response->get_data(), 'id' );
        $this->assertContains( $this->page_comment_id, $ids );

        // Single GET should be allowed.
        $get = new WP_REST_Request( 'GET', '/wp/v2/comments/' . $this->page_comment_id );
        $resp = $this->server->dispatch( $get );
        $this->assertEquals( 200, $resp->get_status() );
        $this->assertEquals( $this->page_comment_id, $resp->get_data()['id'] );

        // Anonymous create should succeed with allowed filter.
        $create = new WP_REST_Request( 'POST', '/wp/v2/comments' );
        $create->set_param( 'post', $this->page_id );
        $create->set_param( 'content', 'Anon on page' );
        $create->set_param( 'author_name', 'Anónimo' );
        $create->set_param( 'author_email', 'anon@example.com' );
        $resp = $this->server->dispatch( $create );
        $this->assertEquals( 201, $resp->get_status() );
        // Cleanup created comment.
        $new_id = $resp->get_data()['id'];
        wp_delete_comment( $new_id, true );
    }

    /**
     * Unauthenticated users should not see comments from protected CPTs.
     */
    public function test_unauthenticated_comment_collection_excludes_protected_cpts() {
        $request  = new WP_REST_Request( 'GET', '/wp/v2/comments' );
        $response = $this->server->dispatch( $request );

        $this->assertEquals( 200, $response->get_status() );

        $data = $response->get_data();
        $ids  = wp_list_pluck( $data, 'id' );

        // Should include the public post comment, but not comments on protected CPTs.
        $this->assertContains( $this->public_comment_id, $ids );
        $this->assertNotContains( $this->task_comment_id, $ids );
        $this->assertNotContains( $this->kb_comment_id, $ids );
    }

    /**
     * Unauthenticated users cannot fetch a single comment from a protected CPT.
     */
    public function test_unauthenticated_cannot_get_single_protected_comment() {
        $request  = new WP_REST_Request( 'GET', '/wp/v2/comments/' . $this->task_comment_id );
        $response = $this->server->dispatch( $request );

        $this->assertEquals( 401, $response->get_status() );

        $data = $response->get_data();
        $this->assertArrayHasKey( 'message', $data );
        $this->assertSame( 'You are not authorized to access this resource.', $data['message'] );
    }

    /**
     * Unauthenticated users cannot create comments on protected CPTs.
     */
    public function test_unauthenticated_cannot_create_comment_on_protected_cpt() {
        $request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
        $request->set_param( 'post', $this->task_id );
        $request->set_param( 'content', 'Trying to comment' );
        $request->set_param( 'author_name', 'Anónimo' );
        $request->set_param( 'author_email', 'anon@example.com' );

        $response = $this->server->dispatch( $request );

        $this->assertEquals( 401, $response->get_status() );
        $this->assertSame( 'You are not authorized to access this resource.', $response->get_data()['message'] );

        $kb_request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
        $kb_request->set_param( 'post', $this->kb_post_id );
        $kb_request->set_param( 'content', 'Trying to comment on KB' );
        $kb_request->set_param( 'author_name', 'Anónimo' );
        $kb_request->set_param( 'author_email', 'anon@example.com' );

        $kb_response = $this->server->dispatch( $kb_request );

        $this->assertEquals( 401, $kb_response->get_status() );
        $this->assertSame( 'You are not authorized to access this resource.', $kb_response->get_data()['message'] );
    }

    /**
     * Unauthenticated users cannot delete or edit comments on protected CPTs.
     */
    public function test_unauthenticated_cannot_modify_comment_on_protected_cpt() {
        // Attempt DELETE.
        $delete = new WP_REST_Request( 'DELETE', '/wp/v2/comments/' . $this->task_comment_id );
        $response = $this->server->dispatch( $delete );
        $this->assertEquals( 401, $response->get_status() );
        $this->assertSame( 'You are not authorized to access this resource.', $response->get_data()['message'] );

        // Attempt UPDATE.
        $update = new WP_REST_Request( 'PUT', '/wp/v2/comments/' . $this->task_comment_id );
        $update->set_param( 'content', 'Edit intent' );
        $response = $this->server->dispatch( $update );
        $this->assertEquals( 401, $response->get_status() );
        $this->assertSame( 'You are not authorized to access this resource.', $response->get_data()['message'] );
    }

    /**
     * The classic global comments feed must not leak comments from protected CPTs.
     *
     * This exercises the WP_Query comment-feed SQL path (served independently of REST)
     * to ensure decker_task / decker_kb comments are excluded while normal post and
     * page comments remain visible.
     */
    public function test_comments_feed_excludes_protected_cpt_comments() {
        $feed_query = new WP_Query( array(
            'feed'        => 'comments-rss2',
            'withcomments' => 1,
            'post_status' => 'publish',
        ) );

        $this->assertTrue( $feed_query->is_comment_feed() );

        $feed_comment_ids = wp_list_pluck( (array) $feed_query->comments, 'comment_ID' );
        $feed_comment_ids = array_map( 'intval', $feed_comment_ids );

        // Public post and page comments remain visible in the feed.
        $this->assertContains( (int) $this->public_comment_id, $feed_comment_ids );
        $this->assertContains( (int) $this->page_comment_id, $feed_comment_ids );

        // Protected CPT comments must be excluded.
        $this->assertNotContains( (int) $this->task_comment_id, $feed_comment_ids );
        $this->assertNotContains( (int) $this->kb_comment_id, $feed_comment_ids );

        wp_reset_postdata();
    }

    /**
     * A comment posted over REST carries its date in the site's date_format,
     * the same one the server-rendered comments use.
     *
     * @dataProvider date_formats
     *
     * @param string $format The date_format option.
     */
    public function test_new_comment_returns_date_in_site_format( $format ) {
        update_option( 'date_format', $format );
        wp_set_current_user( $this->admin_id );

        $request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
        $request->set_body_params( array( 'post' => $this->task_id, 'content' => 'Hola' ) );
        $response = $this->server->dispatch( $request );

        $this->assertSame( 201, $response->get_status() );
        $data = $response->get_data();
        $this->assertSame( get_comment_date( $format, $data['id'] ), $data['date_formatted'] );
        $this->assertSame( get_comment_date( '', $data['id'] ), $data['date_formatted'] );
        wp_delete_comment( $data['id'], true );
    }

    /**
     * Date formats a site may use.
     *
     * @return array
     */
    public function date_formats() {
        return array(
            'day first' => array( 'd/m/Y' ),
            'ISO'       => array( 'Y-m-d' ),
            'long'      => array( 'j \\d\\e F \\d\\e Y' ),
        );
    }
}
