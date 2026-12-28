<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
    <h1 class="text-2xl font-semibold tracking-tight text-foreground">{{ $t("Activities") }}</h1>
    <div class="flex w-full flex-wrap items-center justify-end gap-2 sm:w-auto">
      <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
        <select v-model="current.type" :aria-label="$t('Type')" class="field sm:!w-44">
          <option value="">{{ $t("All types") }}</option>
          <option :value="type" v-for="(type, key) in types" :key="key">{{ names[type] ?? type }}</option>
        </select>
        <select v-model="current.action" :aria-label="$t('Action')" class="field sm:!w-44">
          <option value="">{{ $t("All actions") }}</option>
          <option :value="action" v-for="(action, key) in actions" :key="key">{{ names[action] ?? action }}</option>
        </select>
      </div>
      <button
        type="button"
        :aria-label="$t('Filter')"
        v-tooltip="$t('Filter')"
        class="btn btn-neutral btn-icon"
        @click="fetchActivity(1)"
      >
        <Icon name="filter_alt" />
      </button>
      <button
        v-if="current.type || current.action"
        type="button"
        :aria-label="$t('Clear Filter')"
        v-tooltip="$t('Clear Filter')"
        class="btn btn-neutral btn-icon"
        @click="clearFilter"
      >
        <Icon name="filter_alt_off" />
      </button>
      <RefreshButton :loading="refreshing" @click="fetchActivity(pagination.current_page)" />
    </div>
  </div>

  <div class="h-full mt-5">
    <Table :head="thead" v-if="activities.length > 0" :busy="refreshing">
      <tr
        class="hover:bg-muted/50"
        v-for="user_activity in activities"
        :key="user_activity"
      >
        <td class="whitespace-nowrap py-3 px-4 pl-5">
          {{ user_activity.ip || "-" }}
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ names[user_activity.on] ?? user_activity.on }}
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ (names[user_activity.action] ?? user_activity.action) || "-" }}
        </td>
        <td class="py-3 px-4 min-w-[280px] break-words">
          {{ user_activity.content ? user_activity.content : "-" }}
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ formatDate(user_activity.created_at) }}
        </td>
      </tr>
      <template #pagination>
        <Pagination
          v-model:perPage="per_page"
          :pagination="pagination"
          :busy="refreshing"
          @page-change="handlePageChange"
          @per-page-change="handlePerPageChange"
        />
      </template>
    </Table>
    <template v-else>
      <TableSkeleton :head="thead" v-if="refreshing" />
      <Table :head="thead" v-else>
        <tr>
          <td colspan="5" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? $t("Please wait...") : $t("No Activities Found") }}
          </td>
        </tr>
      </Table>
    </template>
  </div>
</template>

<script>
export default {
  name: "Activity",
  data() {
    return {
      breadcrumb: {
        // title: "Account",
        icon: "account_box",
        pages: [{ name: "Account" },{ name: "Activities" }],
      },
      thead: [
        { title: "IP Address", classes: "text-nowrap pl-5" },
        { title: "Type" },
        { title: "Action" },
        { title: "Description" },
        { title: "Date & Time"},
      ],
      activities: [],
      names: {},
      types: [],
      actions: [],
      current: {
        type: "",
        action: "",
      },
      filter: {
        type: "",
        action: "",
      },
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      per_page: 10,
      refreshing: false,
    };
  },

  computed: {
    isFilterActive() {
      return this.current.type !== "" || this.current.action !== "";
    },
  },

  methods: {
    clearFilter() {
      this.current.type = "";
      this.current.action = "";
      this.fetchActivity();
    },
    async fetchActivity(page = "") {
      this.refreshing = true;
      let url = `/activities?page=${page}&per_page=${this.per_page}&type=${this.current.type}&action=${this.current.action}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.activities = data.activities.data;
          this.types = data.types;
          this.names = data.names ?? {};
          this.actions = data.actions;

          this.pagination = {
            current_page: data.activities.current_page,
            last_page: data.activities.last_page,
            per_page: data.activities.per_page,
            total: data.activities.total,
            next_page_url: data.activities.next_page_url,
            prev_page_url: data.activities.prev_page_url,
          };
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.refreshing = false;
        });
    },
    handlePageChange(newPage) {
      this.fetchActivity(newPage);
    },
    handlePerPageChange() {
      this.fetchActivity(1);
    },
  },
  mounted() {
    this.fetchActivity();
  },
};
</script>
