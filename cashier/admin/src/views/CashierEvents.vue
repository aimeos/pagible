<!-- @license MIT, https://opensource.org/license/mit -->

<script>
import {
  mdiCancel,
  mdiCartCheck,
  mdiCartRemove,
  mdiMagnify,
  mdiPlaylistCheck,
  mdiRefresh,
  mdiUpdate,
} from "@mdi/js";
import { LIST } from "../graphql";

const ACTIONS = {
  grant: { color: "success", icon: mdiCartCheck },
  renew: { color: "info", icon: mdiUpdate },
  revoke: { color: "warning", icon: mdiCartRemove },
  ignored: { color: "error", icon: mdiCancel },
};

export default {
  name: "CashierEvents",

  props: {
    // plugin panel definition passed by the admin
    panel: { type: Object, default: null },
  },

  inject: {
    apollo: {},
    messages: {},
    // filter sidebar of the admin, not available outside of its plugin panel
    pluginAside: { default: null },
  },

  data() {
    const defaults = { action: null };

    return {
      loading: true,
      failed: false,
      items: [],
      page: 1,
      last: 1,
      total: 0,
      term: "",
      filter: this.pluginAside?.(() => this.asideContent, defaults) ?? defaults,
      // counts list requests to ignore outdated responses
      loadSeq: 0,
    };
  },

  setup() {
    return { mdiMagnify, mdiRefresh };
  },

  computed: {
    actions() {
      return {
        grant: this.$pgettext("cashier", "Granted"),
        renew: this.$pgettext("cashier", "Renewed"),
        revoke: this.$pgettext("cashier", "Revoked"),
        ignored: this.$pgettext("cashier", "Ignored"),
      };
    },

    asideContent() {
      return [
        {
          key: "action",
          title: this.$pgettext("cashier", "Action"),
          open: true,
          items: [
            {
              title: this.$pgettext("cashier", "All"),
              icon: mdiPlaylistCheck,
              value: { action: null },
            },
            ...Object.entries(this.actions).map(([action, title]) => ({
              title,
              icon: ACTIONS[action].icon,
              value: { action },
            })),
          ],
        },
      ];
    },
  },

  created() {
    this.timer = null;

    this.$watch(
      () => this.filter.action,
      () => this.reload(),
    );
    this.$watch(
      () => this.term,
      () => {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.reload(), 500);
      },
    );
    this.$watch(
      () => this.page,
      () => this.load(),
    );
  },

  mounted() {
    this.load();
  },

  beforeUnmount() {
    clearTimeout(this.timer);
    // responses of running requests are ignored after leaving the page
    this.loadSeq++;
  },

  methods: {
    color(action) {
      return ACTIONS[action]?.color;
    },

    dateText(value) {
      return new Date(value).toLocaleString(this.$vuetify.locale.current);
    },

    async load() {
      const seq = ++this.loadSeq;
      this.loading = true;

      try {
        const { data } = await this.apollo.query({
          query: LIST,
          variables: {
            action: this.filter.action,
            term: (this.term ?? "").trim() || null,
            page: this.page,
          },
          fetchPolicy: "network-only",
        });

        if (seq !== this.loadSeq) return;

        this.items = data.cmsCashierEvents.data;
        this.last = data.cmsCashierEvents.paginatorInfo.lastPage;
        this.total = data.cmsCashierEvents.paginatorInfo.total;
        this.failed = false;
      } catch (error) {
        if (seq === this.loadSeq) {
          this.failed = true;
          this.messages.error(this.$pgettext("cashier", "Error fetching purchases"), error);
        }
      } finally {
        if (seq === this.loadSeq) {
          this.loading = false;
        }
      }
    },

    reasonText(reason) {
      const reasons = {
        metadata: this.$pgettext("cashier", "Payment doesn't match the product"),
        source: this.$pgettext("cashier", "Payment without ID"),
        user: this.$pgettext("cashier", "User not found"),
        verify: this.$pgettext("cashier", "Payment doesn't match the signed data"),
        period: this.$pgettext("cashier", "Invalid billing period"),
      };

      return reasons[reason] ?? reason;
    },

    // changed filters start at the first page, which is loaded by the page watcher if it changes
    reload() {
      if (this.page !== 1) {
        this.page = 1;
      } else {
        this.load();
      }
    },

    userText(item) {
      if (!item.user) {
        return this.$pgettext("cashier", "Deleted user (%{id})", { id: item.user_id });
      }

      return item.user.name ? `${item.user.name} <${item.user.email}>` : item.user.email;
    },
  },
};
</script>

<template>
  <v-container class="cashier-events">
    <v-sheet class="box scroll">
      <p class="item-subtitle mb-4">
        {{
          $pgettext(
            "cashier",
            "Access granted, renewed, and revoked by payments and ignored payments.",
          )
        }}
      </p>

      <div class="header">
        <div class="search">
          <v-text-field
            v-model="term"
            :prepend-inner-icon="mdiMagnify"
            :label="$pgettext('cashier', 'Role, payment ID, or e-mail')"
            variant="underlined"
            hide-details
            clearable
          />
        </div>

        <div class="layout">
          <v-btn
            :title="$pgettext('cashier', 'Refresh')"
            :icon="mdiRefresh"
            :loading="loading"
            class="btn-reload"
            variant="text"
            @click="load"
          />
        </div>
      </div>

      <p v-if="!loading && items.length" class="item-subtitle total">
        {{ $pgettext("cashier", "Entries: %{count}", { count: total }) }}
      </p>

      <v-list class="items" role="list">
        <v-list-item
          v-for="item in items"
          :key="item.id"
          class="border-b rounded-0 pa-1"
          role="listitem"
        >
          <div class="item-content">
            <div class="item-text">
              <div class="item-head">
                <span class="item-title">
                  <span v-if="item.quantity > 1" class="item-quantity">{{ item.quantity }} ×</span>
                  {{ item.role || "—" }}
                </span>
              </div>
              <div class="item-subtitle item-user">{{ userText(item) }}</div>
              <div class="item-subtitle item-source">
                {{ item.provider }} · {{ item.source_id }}
              </div>
            </div>

            <div class="item-aux text-end">
              <div>
                <v-chip :color="color(item.action)" class="item-action" size="small">
                  {{ actions[item.action] ?? item.action }}
                </v-chip>
              </div>
              <div class="item-subtitle item-date">{{ dateText(item.occurred_at) }}</div>
              <div
                v-if="item.action === 'grant' || item.action === 'renew'"
                class="item-subtitle item-ends"
              >
                {{
                  item.ends_at
                    ? $pgettext("cashier", "Until: %{date}", { date: dateText(item.ends_at) })
                    : $pgettext("cashier", "Unlimited")
                }}
              </div>
              <div v-if="item.reason" class="item-subtitle item-reason">
                {{ reasonText(item.reason) }}
              </div>
            </div>
          </div>
        </v-list-item>
      </v-list>

      <p v-if="loading" class="loading">
        {{ $pgettext("cashier", "Loading") }}
        <CmsLoadingSpinner width="32" height="32" />
      </p>
      <p v-else-if="failed && !items.length" class="notfound load-error">
        {{ $pgettext("cashier", "Error fetching purchases") }}
        <v-btn class="btn-retry" variant="text" @click="load">{{
          $pgettext("cashier", "Refresh")
        }}</v-btn>
      </p>
      <p v-else-if="!items.length" class="notfound">
        {{ $pgettext("cashier", "No entries found") }}
      </p>

      <v-pagination v-if="last > 1" v-model="page" :length="last" />
    </v-sheet>
  </v-container>
</template>
