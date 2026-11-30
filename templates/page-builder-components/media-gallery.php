<?php
/**
 * Media gallery — centered Embla carousel with height + pagination variants.
 *
 * @package Borgodasso
 *
 * @var int[]       $image_ids                Attachment IDs.
 * @var int         $mobile_prepend_image_id  Optional image shown as first slide on mobile only.
 * @var string      $height                   660 | 595 | 758.
 * @var string      $pagination               none | numbers | counter.
 * @var string|null $section_id               Unique ID for aria labelling.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$image_ids               = isset( $image_ids ) && is_array( $image_ids ) ? array_values( array_filter( array_map( 'intval', $image_ids ) ) ) : array();
$mobile_prepend_image_id = isset( $mobile_prepend_image_id ) ? (int) $mobile_prepend_image_id : 0;
$height                  = $height ?? '660';
$pagination              = $pagination ?? 'none';
$section_id              = $section_id ?? wp_unique_id( 'media-gallery-' );

$allowed_heights     = array( '660', '595', '758' );
$allowed_paginations = array( 'none', 'numbers', 'counter' );

if ( ! in_array( $height, $allowed_heights, true ) ) {
	$height = '660';
}

if ( ! in_array( $pagination, $allowed_paginations, true ) ) {
	$pagination = 'none';
}

if ( count( $image_ids ) < 2 ) {
	return;
}

// Avoid duplicating the gallery's own first slide.
if ( $mobile_prepend_image_id > 0 && (int) $image_ids[0] === $mobile_prepend_image_id ) {
	$mobile_prepend_image_id = 0;
}

$slides = array();

if ( $mobile_prepend_image_id > 0 ) {
	$slides[] = array(
		'id'          => $mobile_prepend_image_id,
		'mobile_only' => true,
	);
}

foreach ( $image_ids as $image_id ) {
	$slides[] = array(
		'id'          => $image_id,
		'mobile_only' => false,
	);
}

$slide_count      = count( $image_ids );
$height_class     = 'media-gallery--height-' . $height;
$pagination_class = 'media-gallery--pagination-' . $pagination;
$show_pagination  = 'none' !== $pagination;
?>
<section
	class="media-gallery section <?php echo esc_attr( $height_class ); ?> <?php echo esc_attr( $pagination_class ); ?>"
	data-media-gallery
	data-media-gallery-pagination="<?php echo esc_attr( $pagination ); ?>"
	<?php echo $mobile_prepend_image_id > 0 ? ' data-media-gallery-has-mobile-prepend' : ''; ?>
	aria-roledescription="<?php echo esc_attr__( 'carousel', 'borgodasso' ); ?>"
	aria-label="<?php echo esc_attr__( 'Media gallery', 'borgodasso' ); ?>"
	id="<?php echo esc_attr( $section_id ); ?>">
	<div class="media-gallery__frame">
		<div class="media-gallery__viewport" data-media-gallery-viewport>
			<div class="media-gallery__container">
				<?php foreach ( $slides as $index => $slide ) : ?>
					<?php
					$image_id    = (int) $slide['id'];
					$mobile_only = ! empty( $slide['mobile_only'] );
					$alt         = borgodasso_attachment_alt(
						$image_id,
						sprintf(
							/* translators: %d: slide number */
							__( 'Gallery image %d', 'borgodasso' ),
							$index + 1
						)
					);
					$slide_class = 'media-gallery__slide';
					if ( $mobile_only ) {
						$slide_class .= ' media-gallery__slide--mobile-only';
					}
					?>
					<div
						class="<?php echo esc_attr( $slide_class ); ?>"
						<?php echo $mobile_only ? ' data-media-gallery-mobile-only' : ''; ?>>
						<figure class="media-gallery__media">
							<?php
							$blur_open = borgodasso_blur_up_open( $image_id );
							echo wp_get_attachment_image(
								$image_id,
								'borgodasso_gallery',
								false,
								array(
									'class'    => 'media-gallery__img',
									'alt'      => $alt,
									'loading'  => $index < 2 ? 'eager' : 'lazy',
									'decoding' => 'async',
									'sizes'    => '(min-width: 768px) 440px, 70vw',
								)
							);
							borgodasso_blur_up_close( $blur_open );
							?>
						</figure>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<button
			type="button"
			class="media-gallery__arrow media-gallery__arrow--prev"
			data-media-gallery-prev
			aria-controls="<?php echo esc_attr( $section_id ); ?>"
			aria-label="<?php echo esc_attr__( 'Previous image', 'borgodasso' ); ?>">
			<?php
			borgodasso_template(
				'objects/svg',
				array(
					'name'  => 'arrow',
					'class' => 'media-gallery__arrow-icon media-gallery__arrow-icon--prev',
				)
			);
			?>
		</button>

		<button
			type="button"
			class="media-gallery__arrow media-gallery__arrow--next"
			data-media-gallery-next
			aria-controls="<?php echo esc_attr( $section_id ); ?>"
			aria-label="<?php echo esc_attr__( 'Next image', 'borgodasso' ); ?>">
			<?php
			borgodasso_template(
				'objects/svg',
				array(
					'name'  => 'arrow',
					'class' => 'media-gallery__arrow-icon media-gallery__arrow-icon--next',
				)
			);
			?>
		</button>

		<?php if ( $show_pagination ) : ?>
			<div
				class="media-gallery__pagination"
				data-media-gallery-pagination-el
				<?php if ( 'counter' === $pagination ) : ?>
				aria-live="polite"
				<?php else : ?>
				role="tablist"
				aria-label="<?php echo esc_attr__( 'Gallery slides', 'borgodasso' ); ?>"
				<?php endif; ?>>
				<?php if ( 'counter' === $pagination ) : ?>
					<span class="media-gallery__counter">
						<span data-media-gallery-current>01</span>/<span data-media-gallery-total><?php echo esc_html( str_pad( (string) $slide_count, 2, '0', STR_PAD_LEFT ) ); ?></span>
					</span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</section>