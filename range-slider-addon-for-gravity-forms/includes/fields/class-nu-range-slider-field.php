<?php
if (!defined('ABSPATH')) {
    exit;
}

if (! class_exists('GFForms'))
    die();

class GF_Field_NURSlider extends GF_Field {

    public $type = 'nurslider';


    public function get_form_editor_field_title() {
        return (esc_attr__('Range Slider', 'range-slider-addon-for-gravity-forms'));
    }

    public function get_form_editor_field_settings() {
        return array(
            'conditional_logic_field_setting',
            'prepopulate_field_setting',
            'error_message_setting',
            'label_setting',
            'admin_label_setting',
            'rules_setting',
            'duplicate_setting',
            'description_setting',
            'css_class_setting',
        );
    }

    public function is_conditional_logic_supported() {
        return true;
    }

    public function get_field_input($form, $value = '', $entry = null) {

        $is_entry_detail = $this->is_entry_detail();
        $is_form_editor  = $this->is_form_editor();
        $is_admin        = $is_entry_detail || $is_form_editor;

        $form_id  = $form['id'];
        $id       = intval($this->id);
        $field_id = $is_admin || $form_id == 0  ? "input_$id" : 'input_' . $form_id . "_$id";

        $size          = $this->size;
        $disabled_text = $is_form_editor ? "disabled='disabled'" : '';
        $class_suffix  = $is_entry_detail ? '_admin' : '';
        $class         = $this->type . ' ' . $size . $class_suffix;
        $invalid_attribute  = $this->failed_validation ? 'aria-invalid="true"' : 'aria-invalid="false"';

        $min        = isset($this->rangeValueMin) && is_numeric($this->rangeValueMin) ? (float) $this->rangeValueMin : 1;
        $max        = isset($this->rangeValueMax) && is_numeric($this->rangeValueMax) ? (float) $this->rangeValueMax : 100;
        $prefix     = isset($this->valuePrefixGField) && '' != $this->valuePrefixGField ? self::gfrs_sanitize_prefix($this->valuePrefixGField) : "$";
        $showValue  = isset($this->showValueGField) && '' != $this->showValueGField ? $this->showValueGField : "";
        $step       = isset($this->rangeValueStep) && '' != $this->rangeValueStep ? $this->rangeValueStep : 1;

        if ('' == $value) {
            $value = isset($this->rangeDValueGField) && '' != $this->rangeDValueGField ? $this->rangeDValueGField : ($min + $max) / 2;
        }

        $input = '<div class="ginput_container ginput_container_nurslider">';

        $input .= '<div id="gfrs_rangeslider_' . $id . '"></div>';

        $input .= '<input type="hidden" name="input_' . $id . '" id="' . $field_id . '" value="' . esc_attr($value) . '" class="' . esc_attr($class) . '" ' . $invalid_attribute . ' />';

        $input .= '</div>';

        $script = $this->gfrs_admin_script($id, $min, $max, $prefix, $showValue, $step);

        if (is_admin()) $input .= "<script>$script</script>";

        return $input;
    }

    public function gfrs_admin_script($id, $min, $max, $prefix, $showValue, $step) {

        // Force the slider configuration into safe primitives before it reaches the inline script.
        $id      = absint($id);
        $min     = (float) $min;
        $max     = (float) $max;
        $step    = (float) $step;
        $prefix  = wp_json_encode((string) $prefix, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $script = "
            function gfrs_range_slider_init_$id(){
                var slider = document.getElementById('gfrs_rangeslider_$id'),
                inputNumber = document.getElementById('input_$id'),
                start = [inputNumber.value.replace( /[^\d.]/g, '' )];

                var options = {
                    start: start,
                    connect: 'lower',
                    tooltips: false,
                    range: {
                        'min': $min,
                        'max': $max
                    },
                    format: wNumb({
                        decimals: 0,
                        thousand: ',',
                        prefix: $prefix
                    })
                };

                if( $step > 0 ) {
                    options.step = $step;
                } else {
                    options.step = 1;
                }

                noUiSlider.create(slider, options )
            }
            document.onreadystatechange = gfrs_range_slider_init_$id();
        ";

        return $script;
    }


    public function get_value_merge_tag($value, $input_id, $entry, $form, $modifier, $raw_value, $url_encode, $esc_html, $format, $nl2br) {
        $source  = ! rgblank($raw_value) ? $raw_value : $value;
        $cleaned = $this->gfrs_clean_slider_value($source);

        // Calculations read this merge tag with :price / :value and strip every
        // non-numeric character, so a prefix such as "Rs." would corrupt the
        // number. Those modifiers (and :numeric) always get the plain number.
        $modifiers = array_map('trim', explode(',', strtolower((string) $modifier)));
        if (array_intersect($modifiers, array('price', 'value', 'numeric'))) {
            return GFCommon::format_number($cleaned, $this->numberFormat);
        }

        $display = $this->gfrs_format_display_value($cleaned);

        if ($url_encode) {
            return urlencode($display);
        }

        return ($esc_html || 'html' === $format) ? esc_html($display) : $display;
    }

    /**
     * Builds the value shown to people: the prefix plus the number with a
     * thousands separator, matching what the slider showed on the form.
     *
     * The result is NOT escaped; callers escape it for their context.
     *
     * @param string $number A cleaned numeric value.
     *
     * @return string
     */
    public function gfrs_format_display_value($number) {
        if (rgblank($number)) {
            return '';
        }

        $number_format = $this->numberFormat ? $this->numberFormat : 'decimal_dot';
        $formatted     = GFCommon::format_number($number, $number_format, '', true);

        // A currency format already adds its own symbol.
        if ('currency' === $number_format) {
            return $formatted;
        }

        return self::gfrs_sanitize_prefix($this->valuePrefixGField) . $formatted;
    }

    public function get_value_submission($field_values, $get_from_post_global_var = true) {

        $value = $this->get_input_value_submission('input_' . $this->id, $this->inputName, $field_values, $get_from_post_global_var);

        // Only allow numeric data through so injected markup can never reach the stored entry.
        $value = $this->gfrs_clean_slider_value($value);

        if ($this->numberFormat == 'currency') {
            require_once(GFCommon::get_base_path() . '/currency.php');
            $currency = new RGCurrency(GFCommon::get_currency());
            $value    = $currency->to_number($value);
        } else if ($this->numberFormat == 'decimal_comma') {
            $value = GFCommon::clean_number($value, 'decimal_comma');
        } else if ($this->numberFormat == 'decimal_dot') {
            $value = GFCommon::clean_number($value, 'decimal_dot');
        }

        return $value;
    }


    public function validate($value, $form) {

        $cleaned_value = GFCommon::clean_number($value, 'decimal_dot');

        if ($this->isRequired && rgblank($cleaned_value)) {
            // If it's required and empty, fail validation.
            $this->failed_validation = true;
            $this->validation_message = empty($this->errorMessage) ? esc_html__('This field is required.', 'range-slider-addon-for-gravity-forms') : $this->errorMessage;
        } else if (! rgblank($value) && !is_numeric($cleaned_value)) {
            // If it's not a valid number, fail validation.
            $this->failed_validation  = true;
            $this->validation_message = empty($this->errorMessage) ? esc_html__('Please enter a valid number.', 'range-slider-addon-for-gravity-forms') : $this->errorMessage;
        }
    }

    public function get_value_save_entry($value, $form, $input_name, $lead_id, $lead) {
        // Never persist anything other than a plain number.
        return $this->gfrs_clean_slider_value($value);
    }

    /**
	 * Reduces any submitted value to a plain number, dropping everything else
	 * (markup, script, quotes) in the process.
	 *
	 * @param string|array $value The raw submitted value.
	 *
	 * @return string
	 */
	public function gfrs_clean_slider_value( $value ) {
		if ( is_array( $value ) ) {
			$value = rgar( $value, 0 );
		}

		if ( rgblank( $value ) ) {
			return $value;
		}

		$cleaned = GFCommon::clean_number( $value, 'decimal_dot' );

		return is_numeric( $cleaned ) ? $cleaned : '';
	}


    /**
     * Sanitizes the custom slider settings when the form is saved.
     *
     * Gravity Forms only sanitizes the core field properties, so the custom
     * properties added by this field must be cleaned here.
     */
    public function sanitize_settings() {
        parent::sanitize_settings();

        foreach (array('rangeValueMin', 'rangeValueMax', 'rangeValueStep', 'rangeDValueGField') as $prop) {
            if (isset($this->$prop)) {
                $this->$prop = self::gfrs_sanitize_number_setting($this->$prop);
            }
        }

        if (isset($this->showValueGField)) {
            $this->showValueGField = 'show' === $this->showValueGField ? 'show' : '';
        }

        if (isset($this->valuePrefixGField)) {
            $this->valuePrefixGField = self::gfrs_sanitize_prefix($this->valuePrefixGField);
        }
    }

    /**
     * Returns the value when it is numeric, otherwise an empty string.
     *
     * @param mixed $value Setting value.
     *
     * @return string
     */
    public static function gfrs_sanitize_number_setting($value) {
        return is_scalar($value) && is_numeric($value) ? (string) $value : '';
    }

    /**
     * Reduces the prefix to plain text. Spaces are kept because a prefix
     * such as "$ " is a valid choice.
     *
     * @param mixed $prefix Prefix setting value.
     *
     * @return string
     */
    public static function gfrs_sanitize_prefix($prefix) {
        if (! is_scalar($prefix)) {
            return '';
        }

        $prefix = wp_check_invalid_utf8((string) $prefix);

        // wp_strip_all_tags() trims the result, so remember the outer spaces first.
        $leading  = strlen($prefix) - strlen(ltrim($prefix, ' '));
        $trailing = strlen($prefix) - strlen(rtrim($prefix, ' '));

        $clean = str_replace(array('<', '>'), '', wp_strip_all_tags($prefix));

        if ('' === trim($clean)) {
            // Nothing visible is left (e.g. the prefix was only markup or spaces).
            return '' === trim($prefix) ? $prefix : '';
        }

        return str_repeat(' ', $leading) . $clean . str_repeat(' ', $trailing);
    }

    public function is_value_submission_array() {
        return false;
    }

    /**
     * Entry detail page and the {all_fields} merge tag in notifications.
     */
    public function get_value_entry_detail($value, $currency = '', $use_text = false, $format = 'html', $media = 'screen') {

        // Clean first so entries saved before the hardening can no longer inject markup.
        $display = $this->gfrs_format_display_value($this->gfrs_clean_slider_value($value));

        // Plain-text notifications must not contain HTML entities.
        return 'text' === $format ? $display : esc_html($display);
    }

    public function get_value_entry_list($value, $entry, $field_id, $columns, $form) {

        // Clean first so entries saved before the hardening can no longer inject markup.
        return esc_html($this->gfrs_format_display_value($this->gfrs_clean_slider_value($value)));
    }
}


GF_Fields::register(new GF_Field_NURSlider());
