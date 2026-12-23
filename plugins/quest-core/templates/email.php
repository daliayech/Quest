<?php
/**
 * A notification email. Mail programs ignore stylesheets, so everything is tables and inline styles.
 * Vars: $name, $shown (list of { text, url }), $intro, $all { label, url } or null, $prefs, $stop, $lang, $subject,
 * $button (words on the buttons), $foot (replaces the links to choose and stop emails, or '').
 */
defined( 'ABSPATH' ) || exit;

$rtl  = 'ar' === $lang;
$side = $rtl ? 'right' : 'left';
$font = "font-family:'Segoe UI',Tahoma,Arial,sans-serif;";
$logo = get_theme_file_path( 'assets/img/quest-logo.png' );
?>
<!doctype html>
<html lang="<?php echo esc_attr( $lang ); ?>" dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="color-scheme" content="light">
	<title><?php echo esc_html( $subject ); ?></title>
</head>
<body style="margin:0;padding:0;background-color:#f1f0f7;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f1f0f7;">
<tr><td align="center" style="padding:24px 12px;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>" style="max-width:560px;background-color:#ffffff;border:1px solid #6b6788;">
		<tr><td align="<?php echo esc_attr( $side ); ?>" bgcolor="#4b00c8" style="padding:18px 24px;background-color:#4b00c8;background-image:linear-gradient(90deg,#1001f3,#9300a4);<?php echo esc_attr( $font ); ?>font-size:20px;font-weight:700;color:#ffffff;">
			<?php if ( file_exists( $logo ) ) : ?><img src="<?php echo esc_url( get_theme_file_uri( 'assets/img/quest-logo.png' ) ); ?>" alt="" width="32" height="32" style="vertical-align:middle;border:0;margin-<?php echo $rtl ? 'left' : 'right'; ?>:10px;"><?php endif; ?><span style="vertical-align:middle;">Quest</span>
		</td></tr>
		<tr><td align="<?php echo esc_attr( $side ); ?>" style="padding:24px 24px 8px;<?php echo esc_attr( $font ); ?>font-size:16px;line-height:1.5;color:#000000;">
			<?php
			/* translators: %s: member's name */
			echo esc_html( sprintf( __( 'Hi %s,', 'quest-core' ), $name ) );
			if ( '' !== $intro ) {
				echo '<br>' . esc_html( $intro );
			}
			?>
		</td></tr>
		<?php foreach ( $shown as $q_i => $q_item ) : ?>
			<tr><td align="<?php echo esc_attr( $side ); ?>" style="padding:14px 24px;<?php echo $q_i ? 'border-top:1px solid #d9d7e6;' : ''; ?><?php echo esc_attr( $font ); ?>font-size:16px;line-height:1.5;color:#000000;">
				<?php echo esc_html( $q_item['text'] ); ?><br>
				<a href="<?php echo esc_url( $q_item['url'] ); ?>" style="display:inline-block;margin-top:8px;padding:8px 16px;background-color:#4b00c8;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;"><?php echo esc_html( $button ); ?></a>
			</td></tr>
		<?php endforeach; ?>
		<?php if ( $all ) : ?>
			<tr><td align="<?php echo esc_attr( $side ); ?>" style="padding:14px 24px;border-top:1px solid #d9d7e6;<?php echo esc_attr( $font ); ?>font-size:16px;">
				<a href="<?php echo esc_url( $all[1] ); ?>" style="color:#4b00c8;font-weight:700;"><?php echo esc_html( $all[0] ); ?></a>
			</td></tr>
		<?php endif; ?>
		<tr><td align="<?php echo esc_attr( $side ); ?>" style="padding:18px 24px;border-top:1px solid #d9d7e6;<?php echo esc_attr( $font ); ?>font-size:13px;line-height:1.6;color:#2e2c44;">
			<?php if ( $foot ) : echo esc_html( $foot ); else : ?>
			<?php esc_html_e( 'You get this email because you have a Quest account.', 'quest-core' ); ?><br>
			<a href="<?php echo esc_url( $prefs ); ?>" style="color:#4b00c8;"><?php esc_html_e( 'Choose which emails you get', 'quest-core' ); ?></a>
			&nbsp;·&nbsp;
			<a href="<?php echo esc_url( $stop ); ?>" style="color:#4b00c8;"><?php esc_html_e( 'Stop these emails', 'quest-core' ); ?></a>
			<?php endif; ?>
		</td></tr>
	</table>
</td></tr>
</table>
</body>
</html>
