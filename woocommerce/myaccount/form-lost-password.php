<?php
/**
 * Lost password form
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package Borgodasso
 * @version 9.2.0
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_lost_password_form' );

// Guest lost-password form is TP-unreachable (admins never see it while logged in).
$title_text  = function_exists( 'borgodasso_lang_text' ) ? borgodasso_lang_text( 'Reimposta la password', 'Reset password' ) : __( 'Reimposta la password', 'borgodasso' );
$note_text   = function_exists( 'borgodasso_lang_text' ) ? borgodasso_lang_text( 'Inserisci il tuo username o indirizzo email. Riceverai un link per creare una nuova password.', 'Enter your username or email address. You will receive a link to create a new password.' ) : __( 'Inserisci il tuo username o indirizzo email. Riceverai un link per creare una nuova password.', 'borgodasso' );
$send_label  = function_exists( 'borgodasso_lang_text' ) ? borgodasso_lang_text( 'Invia', 'Send' ) : __( 'Invia', 'borgodasso' );
$cancel_label = function_exists( 'borgodasso_lang_text' ) ? borgodasso_lang_text( 'Annulla', 'Cancel' ) : __( 'Annulla', 'borgodasso' );
?>

<div class="account account--logged-out">
	<div class="account__inner">
		<div class="account__content">
			<section class="account-section account-auth__lost" aria-labelledby="account-lost-title">
				<h2 id="account-lost-title" class="account-section__title"><?php echo esc_html( $title_text ); ?></h2>

				<form method="post" class="woocommerce-ResetPassword lost_reset_password account-form">

					<p class="account-form__note"><?php echo esc_html( $note_text ); ?></p>

					<p class="account-field form-row">
						<label class="account-field__label" for="user_login"><?php echo esc_html__( 'Email', 'borgodasso' ); ?></label>
						<input class="account-field__input woocommerce-Input input-text" type="text" name="user_login" id="user_login" autocomplete="username" required aria-required="true" />
					</p>

					<?php do_action( 'woocommerce_lostpassword_form' ); ?>

					<p class="account-form__actions">
						<input type="hidden" name="wc_reset_password" value="true" />
						<button type="submit" class="<?php echo esc_attr( borgodasso_account_button_class() ); ?>" value="<?php echo esc_attr( $send_label ); ?>">
							<?php echo esc_html( $send_label ); ?>
						</button>
						<button
							type="button"
							class="<?php echo esc_attr( borgodasso_account_button_class( 'account-button--outline' ) ); ?>"
							data-account-cancel
							data-fallback-url="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"
						>
							<?php echo esc_html( $cancel_label ); ?>
						</button>
					</p>

					<?php wp_nonce_field( 'lost_password', 'woocommerce-lost-password-nonce' ); ?>

				</form>
			</section>
		</div>
	</div>
</div>

<?php
do_action( 'woocommerce_after_lost_password_form' );
