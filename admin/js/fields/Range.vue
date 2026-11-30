/** @license MIT, https://opensource.org/license/mit */

<script>
import { VRangeSlider } from 'vuetify/components/VRangeSlider'
import Slider from './Slider.vue'

export default {
  extends: Slider,

  tag: VRangeSlider,

  props: {
    modelValue: { type: Array }
  },

  computed: {
    labels() {
      return [this.value[0] ?? '', this.value[1] ?? '']
    },

    value() {
      return this.modelValue ?? this.config.default ?? []
    }
  }
}
</script>
