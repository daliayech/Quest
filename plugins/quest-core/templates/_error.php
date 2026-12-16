<?php
/** Prints one field's error. Expects $errors and $field. */
defined( 'ABSPATH' ) || exit;
if ( ! empty( $errors[ $field ] ) ) : ?>
	<p class="q-field__error" role="alert"><?php echo esc_html( $errors[ $field ] ); ?></p>
<?php endif;
