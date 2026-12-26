<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="md:flex justify-between items-center md:gap-5 gap-3">
    <div class="text-2xl text-foreground xl:w-2/5 min-w-32 font-semibold tracking-tight">
      {{ $t("Activities") }}
    </div>
    <div class="flex-1">
      <div class="sm:flex gap-5 mt-5 md:mt-0">
        <div class="flex-1">
          <div class="grid sm:grid-cols-2 grid-cols-1 sm:gap-5 gap-3">
            <div class="">
              <select
                class="field"
                v-model="current.type"
              >
                <option value="">{{ $t("All types") }}</option>
                <option
                  :value="type_value"
                  v-for="(type_value, type_key) in types"
                  :key="type_key"
                >
                  {{ names[type_value] ?? type_value }}
                </option>
              </select>
            </div>
            <div class="">
              <select
                class="field"
                v-model="current.action"
              >
                <option value="">{{ $t("All actions") }}</option>
                <option
                  :value="action"
                  v-for="(action, key) in actions"
                  :key="key"
                >
                  {{ names[action] ?? action }}
                </option>
              </select>
            </div>
          </div>
        </div>
        <div class="flex flex-wrap justify-end gap-5 mt-5 sm:mt-0">
          <div>
            <button
              v-tooltip="$t('Filter')"
              type="button"
              @click="
                (pagination.current_page = 1),
                  fetchActivity(pagination.current_page)
              " class="btn btn-neutral">
              <span class="inline-flex"><Icon name="filter_alt" :size="18" /></span>
            </button>
          </div>

          <div v-if="current.type || current.action">
            <button
              v-tooltip="$t('Clear Filter')"
              @click="clearFilter"
              type="button" class="btn btn-neutral">
              <span class="inline-flex"><Icon name="filter_alt_off" :size="18" /></span>
            </button>
          </div>
          <div>
            <RefreshButton :loading="refreshing" @click="fetchActivity(pagination.current_page)" />
          </div>
        </div>
      </div>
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
