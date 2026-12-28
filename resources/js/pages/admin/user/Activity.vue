<template>
  <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 pt-5">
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
        v-for="admin_activity in activities"
        :key="admin_activity"
      >
        <td class="whitespace-nowrap py-3 px-4" v-if="admin_activity.user"></td>
        <td class="whitespace-nowrap py-3 px-4 pl-5">
          {{ admin_activity.ip || "-" }}
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ names[admin_activity.on] ?? admin_activity.on }}
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          {{ (names[admin_activity.action] ?? admin_activity.action) || "-" }}
        </td>
        <td class="py-3 px-4 min-w-[280px] break-words">
          {{ admin_activity.content ? admin_activity.content : "-" }}
        </td>
        <td class="whitespace-nowrap px-4 py-3">
          {{ formatDate(admin_activity.created_at) }}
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
        // title: "User",
        icon: "groups",
        pages: [{ name: "Activities" }],
      },
      processing: false,
      thead: [
        { title: "IP Address", classes: "whitespace-nowrap pl-5" },
        "Type",
        "Action",
        "Description",
        { title: "Date & Time", classes: "whitespace-nowrap" },
      ],
      activities: [],
      names: {},
      types: [],
      users: [],
      actions: [],
      filter: {
        types: "",
        action: "",
      },
      current: {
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
      open: false,
    };
  },
  methods: {
    clearFilter() {
      this.current.type = "";
      this.current.action = "";
      this.pagination.current_page = 1;
      this.fetchActivity();
    },

    async fetchActivity(page = 1) {
      const id = this.$route.params.user;
      this.refreshing = true;
      let url = `/admin/users/${id}/activities?page=${page}&per_page=${this.per_page}&type=${this.current.type}&action=${this.current.action}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.actions = data.actions;
          this.types = data.types;
          this.names = data.names ?? {};
          this.activities = data.activities.data;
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
    this.$emit("pass-breadcrumb", this.breadcrumb);
  },
};
</script>
