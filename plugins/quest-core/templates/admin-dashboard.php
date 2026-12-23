<?php
/**
 * wp-admin → Quest Dashboard: everything waiting on an admin.
 * Vars: $queues, $total, $suspended.
 */
defined( 'ABSPATH' ) || exit;

$ago = fn( int $at ): string => $at ? human_time_diff( $at ) : '';
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Dashboard', 'quest-core' ); ?></h1>
	<p style="font-size:14px;"><?php
	echo $total
		/* translators: %s: number of things */
		? esc_html( sprintf( _n( '%s thing is waiting for you.', '%s things are waiting for you.', $total, 'quest-core' ), number_format_i18n( $total ) ) )
		: esc_html__( 'Nothing is waiting for you.', 'quest-core' );
	?></p>

	<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:16px;max-width:1200px;">
		<?php foreach ( $queues as $q ) :
			$n = count( $q['items'] );
			?>
			<div class="card" style="max-width:none;margin:0;padding:12px 16px;display:flex;flex-direction:column;">
				<h2 style="margin:.2em 0;display:flex;justify-content:space-between;gap:12px;">
					<a href="<?php echo esc_url( $q['url'] ); ?>" style="text-decoration:none;"><?php echo esc_html( $q['label'] ); ?></a>
					<span style="<?php echo $n ? 'color:#b32d2e;' : 'color:#646970;font-weight:400;'; ?>"><?php echo esc_html( number_format_i18n( $n ) ); ?></span>
				</h2>
				<p class="description" style="margin:0 0 8px;"><?php echo esc_html( $q['help'] ); ?></p>
				<?php if ( $n ) : ?>
					<ul style="margin:0 0 12px;">
						<?php foreach ( array_slice( $q['items'], 0, Quest_Desk::SHOW ) as $i ) : ?>
							<li style="display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-top:1px solid #dcdcde;margin:0;">
								<a href="<?php echo esc_url( $i['url'] ?: $q['url'] ); ?>" style="overflow-wrap:anywhere;"><?php echo esc_html( $i['text'] ); ?></a>
								<span style="color:#646970;white-space:nowrap;"><?php echo esc_html( $ago( (int) $i['at'] ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<p style="margin:auto 0 4px;"><a class="button button-primary" href="<?php echo esc_url( $q['url'] ); ?>"><?php
						echo $n > Quest_Desk::SHOW
							/* translators: %s: number of things */
							? esc_html( sprintf( __( 'Open all %s', 'quest-core' ), number_format_i18n( $n ) ) )
							: esc_html_x( 'Open', 'button', 'quest-core' );
					?></a></p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>

	<p style="margin-top:20px;"><?php
		/* translators: %s: number of accounts */
		echo esc_html( sprintf( _n( '%s account is suspended right now.', '%s accounts are suspended right now.', count( $suspended ), 'quest-core' ), number_format_i18n( count( $suspended ) ) ) );
	?> <a href="<?php echo esc_url( Quest_Reports::admin_url( array( 'view' => 'accounts' ) ) ); ?>"><?php esc_html_e( 'Warn or suspend an account', 'quest-core' ); ?></a></p>
</div>
