<?php
/**
 * AncestorPress brand header strip.
 *
 * Included at the top of every .wrap.apfare-admin page (and injected above
 * Freemius-managed screens). Ink background, the official AncestorPress mark,
 * the plugin wordmark and the suite tagline - the same treatment as
 * AP Family Trees so the suite reads as one family in wp-admin.
 *
 * @package APFARE_Family_Research
 * @since   0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="apfare-plugin-header" role="banner">
	<div class="apfare-ph-brand">
		<div class="apfare-ph-icon" aria-hidden="true">
			<?php /* Official AncestorPress mark - Paper (#F4F2EC) strokes on Verdant background */ ?>
			<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" width="22" height="22" focusable="false" aria-hidden="true">
				<line x1="128" y1="82" x2="128" y2="128" stroke="#F4F2EC" stroke-width="14" stroke-linecap="round"/>
				<line x1="60" y1="128" x2="196" y2="128" stroke="#F4F2EC" stroke-width="14" stroke-linecap="round"/>
				<line x1="60" y1="128" x2="60" y2="174" stroke="#F4F2EC" stroke-width="14" stroke-linecap="round"/>
				<line x1="128" y1="128" x2="128" y2="174" stroke="#F4F2EC" stroke-width="14" stroke-linecap="round"/>
				<line x1="196" y1="128" x2="196" y2="174" stroke="#F4F2EC" stroke-width="14" stroke-linecap="round"/>
				<circle cx="128" cy="56" r="19" fill="none" stroke="#F4F2EC" stroke-width="14"/>
				<circle cx="60" cy="200" r="19" fill="none" stroke="#F4F2EC" stroke-width="14"/>
				<circle cx="128" cy="200" r="19" fill="none" stroke="#F4F2EC" stroke-width="14"/>
				<circle cx="196" cy="200" r="19" fill="none" stroke="#F4F2EC" stroke-width="14"/>
			</svg>
		</div>
		<div class="apfare-ph-text">
			<span class="apfare-ph-wordmark">AP Family Research</span>
			<span class="apfare-ph-tagline"><?php esc_html_e( 'Tools for Family History', 'ap-family-research' ); ?></span>
		</div>
	</div>
</div>
