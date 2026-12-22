<?php
/**
 * Lost password confirmation.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package Borgodasso
 * @version 3.9.0
 */

defined( 'ABSPATH' ) || exit;

wc_print_notice( esc_html__( 'Password reset email has been sent.', 'woocommerce' ) );

do_action( 'woocommerce_before_lost_password_confirmation_message' );

// Guest lost-password confirmation is TP-unreachable (admins never see it while logged in).
$title_text = function_exists( 'borgodasso_lang_text' )
	? borgodasso_lang_text( 'Reimposta la password', 'Reset password' )
	: __( 'Reimposta la password', 'borgodasso' );

$message = apply_filters(
	'woocommerce_lost_password_confirmation_message',
	esc_html__( 'A password reset email has been sent to the email address on file for your account, but may take several minutes to show up in your inbox. Please wait at least 10 minutes before attempting another reset.', 'woocommerce' )
);
?>

<div class="account account--logged-out">
	<div class="account__inner">
		<div class="account__content">
			<section class="account-section account-auth__lost" aria-labelledby="account-lost-confirm-title">
				<h2 id="account-lost-confirm-title" class="account-section__title"><?php echo esc_html( $title_text ); ?></h2>
				<p class="account-form__note"><?php echo esc_html( $message ); ?></p>
			</section>
		</div>
	</div>
</div>

<?php
do_action( 'woocommerce_after_lost_password_confirmation_message' );
