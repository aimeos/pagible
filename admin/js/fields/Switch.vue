/** @license MIT, https://opensource.org/license/mit */

<script>
import { VSwitch } from 'vuetify/components/VSwitch'
import Checkbox from './Checkbox.vue'

export default {
  extends: Checkbox,

  tag: VSwitch,
  attrs: { color: 'primary', density: 'compact' }
}
</script>
