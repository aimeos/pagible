/** @license MIT, https://opensource.org/license/mit */

<script>
import ListView from './ListView.vue'
import { pageCounts } from '../pagecounts'

/**
 * Page list view counting the pages per translation state for the filter
 */
export default {
  // cached by the keep-alive of the list views
  name: 'ListView',
  extends: ListView,
  mixins: [pageCounts],
  // spread so test stubs match the components registered here
  components: { ...ListView.components },
  // setup() and the router guards aren't merged by "extends"
  setup: ListView.setup,
  beforeRouteLeave: ListView.beforeRouteLeave
}
</script>
