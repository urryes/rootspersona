<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Facts_Panel_Creator
{

    /**
     *
     * @param array $facts
     * @param array $options
     * @return string
     */
    public static function citations_html($citations, $hide_dates)
    {
        if (!$citations) {
            return '';
        }
        /* translators: %s: number of citations for one event. */
        $label = sprintf(__('Event sources (%s)', 'rootspersona'), number_format_i18n(count($citations)));
        $html = '<details class="rp-event-sources"><summary>' . esc_html($label) . '</summary><ol>';
        foreach ($citations as $cite) {
            $html .= '<li><strong>' . esc_html($cite['source']) . '</strong>';
            if ('' !== (string) $cite['page']) {
                $html .= '<div>' . make_clickable(esc_html($cite['page'])) . '</div>';
            }
            if ('' !== (string) $cite['text']) {
                $html .= '<div>' . nl2br(make_clickable(esc_html($cite['text']))) . '</div>';
            }
            if (!$hide_dates && '' !== (string) $cite['date']) {
                $html .= '<div>' . esc_html__('Citation date', 'rootspersona') . ': ' . esc_html(Rootspersona_Date::format($cite['date'])) . '</div>';
            }
            if ('' !== (string) $cite['quality']) {
                $quality = (string) $cite['quality'];
                // GEDCOM enumset-QUAY: keep the original code and explain the author's assessment.
                $labels = array(
                    '0' => __('Unreliable evidence or estimated data', 'rootspersona'),
                    '1' => __('Questionable reliability of evidence', 'rootspersona'),
                    '2' => __('Secondary evidence, recorded after the event', 'rootspersona'),
                    '3' => __('Direct and primary evidence, or predominance of evidence', 'rootspersona'),
                );
                $html .= '<div>' . esc_html__('Evidence quality (QUAY)', 'rootspersona') . ': ' . esc_html($quality)
                    . (isset($labels[$quality]) ? ' — ' . esc_html($labels[$quality]) : '') . '</div>';
            }
            $html .= '</li>';
        }
        return $html . '</ol></details>';
    }

    public static function create($facts, $options)
    {
        $block = '<section class="rp_truncate">';
        $block .= Rootspersona_Persona_Helper::get_banner($options, __('Facts', 'rootspersona'));
        $block .= '<div class="rp_facts">';
        $block .= '<ul>';
        $cnt = isset($facts)?count($facts):0;
        for ($idx = 0; $idx < $cnt; $idx++) {
            $citations = $facts[$idx]['citations'] ?? array();
            if (!$citations && (!isset($facts[$idx]['classification'])
                    || empty($facts[$idx]['classification']))
                && (!isset($facts[$idx]['cause'])
                    || empty($facts[$idx]['cause']))
                && ($options['hide_dates']
                    || !isset($facts[$idx]['date'])
                    || empty($facts[$idx]['date']))
            )
                continue;  // no real meaningfull data, so skip it

            $block .= '<li>';
            if (!$options['hide_dates']
                && isset($facts[$idx]['date'])
                && !empty($facts[$idx]['date'])
            ) {
                $block .= esc_html( Rootspersona_Date::format( $facts[$idx]['date'] ) ) . ' - ';
            }
            $block .= esc_html( $facts[$idx]['type'] );
            $details = trim( ( isset( $facts[$idx]['classification'] ) ? $facts[$idx]['classification'] : '' ) . ' ' . ( isset( $facts[$idx]['cause'] ) ? $facts[$idx]['cause'] : '' ) );
            if ( '' !== $details ) {
                $block .= ' - ' . esc_html( $details );
            }
            if (!$options['hide_places']
                && isset($facts[$idx]['place'])
                && !empty($facts[$idx]['place'])
            ) {
                $block .= ', <span class="rp_place">' . esc_html( $facts[$idx]['place'] ) . '</span>';
            }
            $p = $facts[$idx]['associated_person'];
            if (isset($p)
                && !empty($p)
            ) {
                $block .= ' ' . esc_html__( 'with', 'rootspersona' ) . ' ' . esc_html( $p['name'] );
            }
            $block .= self::citations_html($citations, $options['hide_dates']) . '</li>';
        }
        $block .= '</ul></div></section>';
        return $block;
    }

    public static function create_for_edit($facts, $options) {
        $types = array(
            'Birth' => _x('Birth', 'life event', 'rootspersona'),
            'Death' => _x('Death', 'life event', 'rootspersona'),
            'Marriage' => _x('Marriage', 'life event', 'rootspersona'),
            'Adoption' => __('Adoption', 'rootspersona'),
            'Adult Christening' => __('Adult Christening', 'rootspersona'),
            'Annulment' => __('Annulment', 'rootspersona'),
            'Baptism' => __('Baptism', 'rootspersona'),
            'Bar Mitzvah' => __('Bar Mitzvah', 'rootspersona'),
            'Bas Mitzvah' => __('Bas Mitzvah', 'rootspersona'),
            'Blessing' => __('Blessing', 'rootspersona'),
            'Burial' => __('Burial', 'rootspersona'),
            'Caste' => __('Caste', 'rootspersona'),
            'Census' => __('Census', 'rootspersona'),
            'Christening' => __('Christening', 'rootspersona'),
            'Confirmation' => __('Confirmation', 'rootspersona'),
            'Cremation' => __('Cremation', 'rootspersona'),
            'Divorce' => __('Divorce', 'rootspersona'),
            'Divorce Filed' => __('Divorce Filed', 'rootspersona'),
            'Education' => __('Education', 'rootspersona'),
            'Emmigration' => __('Emigration', 'rootspersona'),
            'Engagement' => __('Engagement', 'rootspersona'),
            'Event' => __('Event', 'rootspersona'),
            'Fact' => __('Fact', 'rootspersona'),
            'First Communion' => __('First Communion', 'rootspersona'),
            'Graduation' => __('Graduation', 'rootspersona'),
            'Head of House' => __('Head of House', 'rootspersona'),
            'Immigration' => __('Immigration', 'rootspersona'),
            'Marriage Bann' => __('Marriage Bann', 'rootspersona'),
            'Marriage Contract' => __('Marriage Contract', 'rootspersona'),
            'Marriage License' => __('Marriage License', 'rootspersona'),
            'Marriage Settlement' => __('Marriage Settlement', 'rootspersona'),
            'Nationality' => __('Nationality', 'rootspersona'),
            'Naturalization' => __('Naturalization', 'rootspersona'),
            'Nobility Title' => __('Nobility Title', 'rootspersona'),
            'Occupation' => __('Occupation', 'rootspersona'),
            'Ordnance' => __('Ordination', 'rootspersona'),
            'Possessions' => __('Possessions', 'rootspersona'),
            'Probate' => __('Probate', 'rootspersona'),
            'Religion' => __('Religion', 'rootspersona'),
            'Residence' => __('Residence', 'rootspersona'),
            'Retirement' => __('Retirement', 'rootspersona'),
            'Social Security Nbr' => __('Social Security Nbr', 'rootspersona'),
            'Will' => __('Will', 'rootspersona'),
        );
        $row = static function ($index, $fact) use ($types) {
            $type = (string) ($fact['type'] ?? '');
            $choices = $types;
            if ('Marriage Constract' === $type) {
                $type = 'Marriage Contract';
            }
            $custom = '' !== $type && !isset($choices[$type]);
            ?>
            <div class="rp-event">
                <label><?php esc_html_e('Event type', 'rootspersona'); ?>
                    <select name="rp_claimtype_<?php echo esc_attr($index); ?>" class="rp-event-type">
                        <?php foreach ($choices as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>" <?php selected($type ?: 'Birth', $value); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                        <option value="__custom" <?php selected($custom); ?>><?php esc_html_e('Custom event', 'rootspersona'); ?></option>
                    </select></label>
                <label class="rp-custom-type" <?php echo $custom ? '' : 'hidden'; ?>><?php esc_html_e('Event name', 'rootspersona'); ?>
                    <input type="text" name="rp_customtype_<?php echo esc_attr($index); ?>" value="<?php echo esc_attr($custom ? $type : ''); ?>"></label>
                <label><?php esc_html_e('Date', 'rootspersona'); ?><input type="text" name="rp_claimdate_<?php echo esc_attr($index); ?>" value="<?php echo esc_attr($fact['date'] ?? ''); ?>"></label>
                <label><?php esc_html_e('Place', 'rootspersona'); ?><input type="text" name="rp_claimplace_<?php echo esc_attr($index); ?>" value="<?php echo esc_attr($fact['place'] ?? ''); ?>"></label>
                <label><?php esc_html_e('Notes', 'rootspersona'); ?><textarea rows="2" name="rp_classification_<?php echo esc_attr($index); ?>"><?php echo esc_textarea($fact['cause'] ?? ''); ?></textarea></label>
                <button type="button" class="button-link rp-remove-event"><?php esc_html_e('Remove event', 'rootspersona'); ?></button>
            </div>
            <?php
        };
        ob_start();
        ?>
        <section class="rp-editor-section" id="rp-events"><h2><?php esc_html_e('Life events', 'rootspersona'); ?></h2>
            <div class="rp-event-list"><?php foreach ((array) $facts as $index => $fact) { $row($index, $fact); } ?></div>
            <template id="rp-event-template"><?php $row('__INDEX__', array()); ?></template>
            <button type="button" class="button" id="rp-add-event"><?php esc_html_e('Add event', 'rootspersona'); ?></button>
        </section>
        <?php
        return ob_get_clean();
    }

}
