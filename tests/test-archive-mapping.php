<?php
/**
 * Tests for mapping term and post type archives to pages.
 *
 * @package PTAM
 */

/**
 * Archive mapping tests.
 */
class Test_Archive_Mapping extends WP_UnitTestCase {

	/**
	 * The plugin.
	 *
	 * @var PostTypeArchiveMapping
	 */
	private $plugin;

	/**
	 * A page to map to.
	 *
	 * @var int
	 */
	private $page_a;

	/**
	 * Another page to map to.
	 *
	 * @var int
	 */
	private $page_b;

	/**
	 * A category.
	 *
	 * @var int
	 */
	private $term;

	/**
	 * Create two pages and a category, and log in as an admin.
	 */
	public function set_up() {
		parent::set_up();

		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
			)
		);

		$this->plugin = PostTypeArchiveMapping::get_instance();
		$this->page_a = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->page_b = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->term   = self::factory()->category->create();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_action( 'edit_term', array( $this->plugin, 'save_mapped_term' ) );
	}

	/**
	 * Clear the submitted form.
	 */
	public function tear_down() {
		unset( $_POST['term_post_type'] );
		parent::tear_down();
	}

	/**
	 * Save a term with a choice from the Archive Mapping dropdown.
	 *
	 * @param int        $term_id   The term to save.
	 * @param int|string $selection A page ID, or "default".
	 */
	private function map_term( $term_id, $selection ) {
		$_POST['term_post_type'] = (string) $selection;
		wp_update_term( $term_id, 'category' );
	}

	/**
	 * Check which page a term is mapped to. Use 0 for none.
	 *
	 * @param int $page_id The expected page.
	 * @param int $term_id The term to check.
	 */
	private function assert_term_mapped_to( $page_id, $term_id ) {
		$this->assertSame( $page_id, (int) get_term_meta( $term_id, '_term_archive_mapping', true ) );
	}

	/**
	 * Check which term a page belongs to. Use 0 for none.
	 *
	 * @param int $term_id The expected term.
	 * @param int $page_id The page to check.
	 */
	private function assert_page_belongs_to( $term_id, $page_id ) {
		$this->assertSame( $term_id, (int) get_post_meta( $page_id, '_term_mapped', true ) );
	}

	/**
	 * Check that a page can be mapped to the book archive on Settings > Reading.
	 *
	 * @param int $page_id The page to map.
	 */
	private function assert_page_can_be_mapped_to_books( $page_id ) {
		$saved = $this->plugin->post_type_save( array( 'book' => $page_id ) );

		$this->assertSame( array( 'book' => $page_id ), $saved );
		$this->assertSame( 'book', get_post_meta( $page_id, '_post_type_mapped', true ) );
		$this->assertFalse( get_option( 'ptam_error_message' ) );
	}

	/**
	 * Setting a term back to Default frees its page.
	 */
	public function test_unmapping_a_term_frees_the_page() {
		$this->map_term( $this->term, $this->page_a );
		$this->assert_term_mapped_to( $this->page_a, $this->term );
		$this->assert_page_belongs_to( $this->term, $this->page_a );

		$this->map_term( $this->term, 'default' );
		$this->assert_term_mapped_to( 0, $this->term );
		$this->assert_page_belongs_to( 0, $this->page_a );
		$this->assert_page_can_be_mapped_to_books( $this->page_a );
	}

	/**
	 * Moving a term to another page frees the first page.
	 */
	public function test_remapping_a_term_frees_the_old_page() {
		$this->map_term( $this->term, $this->page_a );
		$this->map_term( $this->term, $this->page_b );

		$this->assert_term_mapped_to( $this->page_b, $this->term );
		$this->assert_page_belongs_to( $this->term, $this->page_b );
		$this->assert_page_belongs_to( 0, $this->page_a );
		$this->assert_page_can_be_mapped_to_books( $this->page_a );
	}

	/**
	 * A page shared by two terms is only freed when both have let go of it.
	 */
	public function test_shared_page_stays_mapped_until_the_last_term_leaves() {
		$other_term = self::factory()->category->create();
		$this->map_term( $this->term, $this->page_a );
		$this->map_term( $other_term, $this->page_a );

		$this->map_term( $other_term, 'default' );
		$this->assert_page_belongs_to( $this->term, $this->page_a );

		$this->map_term( $this->term, 'default' );
		$this->assert_page_belongs_to( 0, $this->page_a );
	}

	/**
	 * Deleting a term frees its page, unless another term still uses it.
	 */
	public function test_deleting_a_term_frees_the_page() {
		$other_term = self::factory()->category->create();
		$this->map_term( $this->term, $this->page_a );
		$this->map_term( $other_term, $this->page_a );

		wp_delete_term( $other_term, 'category' );
		$this->assert_page_belongs_to( $this->term, $this->page_a );

		wp_delete_term( $this->term, 'category' );
		$this->assert_page_belongs_to( 0, $this->page_a );
		$this->assert_page_can_be_mapped_to_books( $this->page_a );
	}

	/**
	 * Values that aren't a page are ignored.
	 *
	 * @dataProvider data_invalid_pages
	 *
	 * @param string $selection The submitted value.
	 */
	public function test_invalid_page_changes_nothing( $selection ) {
		$this->map_term( $this->term, $selection );
		$this->assertFalse( metadata_exists( 'term', $this->term, '_term_archive_mapping' ) );

		$this->map_term( $this->term, $this->page_a );
		$this->map_term( $this->term, $selection );
		$this->assert_term_mapped_to( $this->page_a, $this->term );
		$this->assert_page_belongs_to( $this->term, $this->page_a );
	}

	/**
	 * Values that aren't a page.
	 *
	 * @return array[]
	 */
	public function data_invalid_pages() {
		return array(
			'empty'        => array( '' ),
			'text'         => array( 'abc' ),
			'missing page' => array( '99999' ),
		);
	}

	/**
	 * Quick Edit and REST saves don't send the dropdown, so the mapping stays.
	 */
	public function test_saving_without_the_dropdown_keeps_the_mapping() {
		$this->map_term( $this->term, $this->page_a );

		unset( $_POST['term_post_type'] );
		wp_update_term( $this->term, 'category', array( 'name' => 'Renamed' ) );

		$this->assert_term_mapped_to( $this->page_a, $this->term );
		$this->assert_page_belongs_to( $this->term, $this->page_a );
	}

	/**
	 * Users who can't edit the term can't change its mapping.
	 */
	public function test_mapping_needs_permission_to_edit_the_term() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->map_term( $this->term, $this->page_a );

		$this->assert_term_mapped_to( 0, $this->term );
	}

	/**
	 * A page in use by a term can't also be a post type archive.
	 */
	public function test_page_in_use_by_a_term_is_refused_for_a_post_type() {
		$this->map_term( $this->term, $this->page_a );

		$this->assertSame( array(), $this->plugin->post_type_save( array( 'book' => $this->page_a ) ) );
		$this->assertStringContainsString( 'already mapped to a term', get_option( 'ptam_error_message' ) );
	}

	/**
	 * Visiting a mapped term archive shows the page.
	 */
	public function test_mapped_term_archive_shows_the_page() {
		$this->map_term( $this->term, $this->page_a );
		$this->go_to( get_term_link( $this->term ) );

		$this->assertTrue( is_page( $this->page_a ) );
		$this->assertSame( array( $this->page_a ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	/**
	 * Visiting a mapped post type archive shows the page.
	 */
	public function test_mapped_post_type_archive_shows_the_page() {
		update_option( 'post-type-archive-mapping', array( 'book' => $this->page_a ) );
		$this->go_to( get_post_type_archive_link( 'book' ) );

		$this->assertFalse( is_post_type_archive() );
		$this->assertSame( array( $this->page_a ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	/**
	 * Archives without a mapping are left alone.
	 */
	public function test_unmapped_archives_are_left_alone() {
		$this->go_to( get_term_link( $this->term ) );
		$this->assertTrue( is_category( $this->term ) );

		$this->go_to( get_post_type_archive_link( 'book' ) );
		$this->assertTrue( is_post_type_archive( 'book' ) );
	}
}
