<?php
/**
 * The Modules screen.
 *
 * Renders the mount point for the React application. Everything interactive
 * happens over the REST routes in Modules_Rest.
 *
 * @package PageCore
 */

namespace PageCore;

defined( 'ABSPATH' ) || exit;

/**
 * PageCore -> Modules.
 */
class Modules_Screen {

	/**
	 * Print the screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'Your account does not have permission to manage PageCore.', 'pagecore' ) );
		}

		?>
		<div class="wrap pagecore-wrap">
			<div id="pagecore-modules-screen" class="pagecore-app">
				<h1><?php echo esc_html__( 'PageCore', 'pagecore' ); ?></h1>
				<p><?php echo esc_html__( 'Loading modules…', 'pagecore' ); ?></p>
			</div>
		</div>
		<?php
	}
}
