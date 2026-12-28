<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Admin Activities") }}</h1>
    <div class="flex w-full flex-wrap items-center justify-end gap-2 sm:w-auto">
      <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
        <select v-model="current.user" :aria-label="$t('User')" class="field col-span-2 sm:!w-44">
          <option value="">{{ $t("All Users") }}</option>
          <option :value="user.id" v-for="user in users" :key="user.id">{{ truncate(user.name, 26) }}</option>
        </select>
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
        @click="fetchAdminActivity(1)"
      >
        <Icon name="filter_alt" />
      </button>
      <button
        v-if="current.type || current.action || current.user"
        type="button"
        :aria-label="$t('Clear Filter')"
        v-tooltip="$t('Clear Filter')"
        class="btn btn-neutral btn-icon"
        @click="clearFilter"
      >
        <Icon name="filter_alt_off" />
      </button>
      <RefreshButton :loading="refreshing" @click="fetchAdminActivity(pagination.current_page)" />
    </div>
  </div>

  <div class="h-full mt-5">
    <Table :head="thead" v-if="activities.length > 0" :busy="refreshing">
      <tr
        class="hover:bg-muted/50"
        v-for="admin_activity in activities"
        :key="admin_activity"
      >
        <td
          class="whitespace-nowrap text-sm py-3 px-4 font-medium truncate pl-5 max-w-[300px]"
        >
          <span
            v-tooltip="admin_activity.user && admin_activity.user.name"
            class="text-brand-text truncate"
            >{{ admin_activity.user ? admin_activity.user.name : "-" }}</span
          >
        </td>

        <td class="whitespace-nowrap text-foreground py-3 px-4">
          {{ names[admin_activity.on] ?? admin_activity.on }}
        </td>
        <td class="whitespace-nowrap text-foreground py-3 px-4">
          {{ (names[admin_activity.action] ?? admin_activity.action) || "-" }}
        </td>
        <td class="text-foreground py-3 px-4 min-w-[280px] break-words">
          {{ admin_activity.content ? admin_activity.content : "-" }}
        </td>
        <td
          class="whitespace-nowrap text-foreground py-3 px-4 truncate max-w-[300px]"
        >
          {{ admin_activity.ip || "-" }}
        </td>
        <td class="whitespace-nowrap text-foreground py-3 px-4">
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
          <td colspan="6" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? $t("Please wait...") : $t("No Activities Found") }}
          </td>
        </tr>
      </Table>
    </template>
  </div>
</template>

<script>
export default {
  name: "AdminActivities",
  data() {
    return {
      breadcrumb: {
        // title: "User Management",
        icon: "groups",
        pages: [
          {
            name: "User Management",
          },
          {
            name: "Activities",
          },
        ],
      },
      pagination: null,
      processing: false,
      thead: [
        {
          title: "User",
          classes: "font-medium text-sm pl-5",
        },
        {
          title: "Type",
          classes: "font-medium text-sm",
        },
        {
          title: "Action",
          classes: "font-medium text-sm",
        },
        {
          title: "Activity",
          classes: "font-medium text-sm",
        },
        {
          title: "IP Address",
          classes: "font-medium text-sm",
        },
        {
          title: "Date & Time",
          classes: "font-medium text-sm",
        },
      ],
      activities: [],
      names: {},
      types: [],
      users: [],
      actions: [],
      current: {
        type: "",
        action: "",
        user: "",
      },
      filter: {
        user: "",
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
  methods: {
    truncate(text, length) {
    return text.length > length ? text.substring(0, length) + '...' : text;
  },
    clearFilter() {
      this.current.user = "";
      this.current.type = "";
      this.current.action = "";
      this.fetchAdminActivity();
    },

    async fetchAdminActivity(page = "") {
      this.refreshing = true;
      let url = `/admin/activities?page=${page}&per_page=${this.per_page}&type=${this.current.type}&action=${this.current.action}&user=${this.current.user}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.activities = data.activities.data;
          this.users = data.users;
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

    handlePerPageChange() {
      this.fetchAdminActivity(1);
    },
    handlePageChange(newPage) {
      this.fetchAdminActivity(newPage);
    },
  },
  mounted() {
    this.fetchAdminActivity();
  },
};
</script>
