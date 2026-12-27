<?php
/**
 * Structured AI generation metadata (post meta, REST exposure, and WP Admin meta box).
 *
 * @package pix-gallery-ratings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Authorization callback for editing generation meta fields.
 *
 * @param bool   $allowed  Whether the user can add the post meta.
 * @param string $meta_key Meta key.
 * @param int    $post_id  Post ID.
 */
function pix_gen_meta_auth_callback( bool $allowed, string $meta_key, int $post_id ): bool {
	unset( $allowed, $meta_key );
	return current_user_can( 'edit_post', $post_id );
}

/**
 * Register REST-exposed AI generation post meta on posts.
 */
function pix_register_generation_meta(): void {
	$string_fields = array(
		'pix_gen_generator'       => 'sanitize_text_field',
		'pix_gen_model'           => 'sanitize_text_field',
		'pix_gen_prompt'          => 'sanitize_textarea_field',
		'pix_gen_negative_prompt' => 'sanitize_textarea_field',
		'pix_gen_params'          => 'sanitize_text_field',
	);

	foreach ( $string_fields as $meta_key => $sanitizer ) {
		register_post_meta(
			'post',
			$meta_key,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'show_in_rest'      => true,
				'sanitize_callback' => $sanitizer,
				'auth_callback'     => 'pix_gen_meta_auth_callback',
			)
		);
	}

	register_post_meta(
		'post',
		'pix_gen_show_prompt',
		array(
			'type'              => 'boolean',
			'single'            => true,
			'default'           => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'rest_sanitize_boolean',
			'auth_callback'     => 'pix_gen_meta_auth_callback',
		)
	);
}
add_action( 'init', 'pix_register_generation_meta' );

/**
 * Whether the post's generation details (prompt, model, params) may be shown publicly.
 *
 * A missing flag means "show" (default); a stored empty/false value means the author explicitly hid it.
 * (WordPress stores boolean false as an empty string, so existence must be checked rather than emptiness.)
 */
function pix_is_prompt_visible( int $post_id ): bool {
	if ( ! metadata_exists( 'post', $post_id, 'pix_gen_show_prompt' ) ) {
		return true;
	}

	return rest_sanitize_boolean( get_post_meta( $post_id, 'pix_gen_show_prompt', true ) );
}

/**
 * Parse a generation parameters string into clean label/value chips.
 *
 * @param string $params Raw parameters string (comma or pipe delimited).
 * @return array<int, array{label: string, value: string}>
 */
function pix_parse_gen_param_chips( string $params ): array {
	if ( '' === trim( $params ) ) {
		return array();
	}

	$parts = preg_split( '/\s*[\|,]\s*/', trim( $params ) );
	if ( ! is_array( $parts ) ) {
		return array();
	}

	$chips = array();
	foreach ( $parts as $part ) {
		if ( ! str_contains( $part, ':' ) ) {
			continue;
		}
		list( $label, $value ) = array_map( 'trim', explode( ':', $part, 2 ) );
		if ( '' !== $label && '' !== $value ) {
			$chips[] = array(
				'label' => $label,
				'value' => $value,
			);
		}
	}

	return $chips;
}

/**
 * Retrieve structured generation metadata for a post, or null if empty/hidden.
 *
 * @return array{
 *     generator: string,
 *     model: string,
 *     prompt: string,
 *     negative_prompt: string,
 *     params: string,
 *     param_chips: array<int, array{label: string, value: string}>,
 *     show_prompt: bool
 * }|null
 */
function pix_get_generation_meta( int $post_id, bool $ignore_visibility = false ): ?array {
	$show = pix_is_prompt_visible( $post_id );

	if ( ! $ignore_visibility && ! $show ) {
		return null;
	}

	$generator       = trim( (string) get_post_meta( $post_id, 'pix_gen_generator', true ) );
	$model           = trim( (string) get_post_meta( $post_id, 'pix_gen_model', true ) );
	$prompt          = trim( (string) get_post_meta( $post_id, 'pix_gen_prompt', true ) );
	$negative_prompt = trim( (string) get_post_meta( $post_id, 'pix_gen_negative_prompt', true ) );
	$params          = trim( (string) get_post_meta( $post_id, 'pix_gen_params', true ) );

	if ( '' === $generator && '' === $model && '' === $prompt && '' === $negative_prompt && '' === $params ) {
		return null;
	}

	return array(
		'generator'       => $generator,
		'model'           => $model,
		'prompt'          => $prompt,
		'negative_prompt' => $negative_prompt,
		'params'          => $params,
		'param_chips'     => pix_parse_gen_param_chips( $params ),
		'show_prompt'     => $show,
	);
}

/**
 * Register WP Admin meta box on Posts to inspect/edit/toggle AI generation details.
 */
function pix_add_generation_meta_box(): void {
	add_meta_box(
		'pix_generation_details',
		__( 'Generation Details (AI)', 'pix-gallery-ratings' ),
		'pix_render_generation_meta_box',
		'post',
		'normal',
		'default'
	);
}
add_action( 'add_meta_boxes', 'pix_add_generation_meta_box' );

/**
 * Render the Generation Details (AI) meta box fields.
 */
function pix_render_generation_meta_box( WP_Post $post ): void {
	wp_nonce_field( 'pix_save_gen_meta', 'pix_gen_meta_nonce' );

	$show            = pix_is_prompt_visible( (int) $post->ID );
	$generator       = (string) get_post_meta( $post->ID, 'pix_gen_generator', true );
	$model           = (string) get_post_meta( $post->ID, 'pix_gen_model', true );
	$prompt          = (string) get_post_meta( $post->ID, 'pix_gen_prompt', true );
	$negative_prompt = (string) get_post_meta( $post->ID, 'pix_gen_negative_prompt', true );
	$params          = (string) get_post_meta( $post->ID, 'pix_gen_params', true );
	?>
	<p>
		<label>
			<input type="checkbox" name="pix_gen_show_prompt" value="1" <?php checked( $show ); ?> />
			<strong><?php esc_html_e( 'Show Generation Details card on artwork page', 'pix-gallery-ratings' ); ?></strong>
		</label>
	</p>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="pix_gen_generator"><?php esc_html_e( 'Generator', 'pix-gallery-ratings' ); ?></label></th>
			<td><input type="text" class="regular-text" id="pix_gen_generator" name="pix_gen_generator" value="<?php echo esc_attr( $generator ); ?>" placeholder="ComfyUI, Draw Things, Automatic1111" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="pix_gen_model"><?php esc_html_e( 'Model', 'pix-gallery-ratings' ); ?></label></th>
			<td><input type="text" class="regular-text" id="pix_gen_model" name="pix_gen_model" value="<?php echo esc_attr( $model ); ?>" placeholder="SDXL, Flux, Illustrious" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="pix_gen_params"><?php esc_html_e( 'Parameters', 'pix-gallery-ratings' ); ?></label></th>
			<td><input type="text" class="large-text" id="pix_gen_params" name="pix_gen_params" value="<?php echo esc_attr( $params ); ?>" placeholder="Steps: 28, Sampler: Euler A, Guidance Scale: 5, Seed: 12345" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="pix_gen_prompt"><?php esc_html_e( 'Positive Prompt', 'pix-gallery-ratings' ); ?></label></th>
			<td><textarea class="large-text code" rows="4" id="pix_gen_prompt" name="pix_gen_prompt"><?php echo esc_textarea( $prompt ); ?></textarea></td>
		</tr>
		<tr>
			<th scope="row"><label for="pix_gen_negative_prompt"><?php esc_html_e( 'Negative Prompt', 'pix-gallery-ratings' ); ?></label></th>
			<td><textarea class="large-text code" rows="3" id="pix_gen_negative_prompt" name="pix_gen_negative_prompt"><?php echo esc_textarea( $negative_prompt ); ?></textarea></td>
		</tr>
	</table>
	<?php
}

/**
 * Save Generation Details (AI) meta box values safely.
 */
function pix_save_generation_meta_box( int $post_id ): void {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}
	if (
		! isset( $_POST['pix_gen_meta_nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pix_gen_meta_nonce'] ) ), 'pix_save_gen_meta' )
	) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$show = isset( $_POST['pix_gen_show_prompt'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['pix_gen_show_prompt'] ) );
	update_post_meta( $post_id, 'pix_gen_show_prompt', $show );

	$text_fields = array(
		'pix_gen_generator' => 'sanitize_text_field',
		'pix_gen_model'     => 'sanitize_text_field',
		'pix_gen_params'    => 'sanitize_text_field',
	);
	foreach ( $text_fields as $key => $cb ) {
		$val = isset( $_POST[ $key ] ) ? call_user_func( $cb, wp_unslash( $_POST[ $key ] ) ) : '';
		update_post_meta( $post_id, $key, (string) $val );
	}

	$textarea_fields = array(
		'pix_gen_prompt',
		'pix_gen_negative_prompt',
	);
	foreach ( $textarea_fields as $key ) {
		$val = isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
		update_post_meta( $post_id, $key, $val );
	}
}
add_action( 'save_post_post', 'pix_save_generation_meta_box' );
