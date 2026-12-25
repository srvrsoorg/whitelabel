<template>
  <div class="flex gap-3 justify-between items-center pt-5">
    <h1 class="text-2xl text-foreground font-semibold tracking-tight">Login History</h1>

    <RefreshButton :loading="refreshing" @click="fatchloginHistory(pagination.current_page)" />
  </div>

  <div class="h-full mt-5">
    <Table :head="thead" v-if="login.length > 0">
      <tr
        class="hover:bg-muted/50"
        v-for="item in login"
        :key="item"
      >
        <td class="whitespace-nowrap text-left py-3 px-4 pl-5">
          {{ item.ip }}
        </td>
        <td class="whitespace-nowrap py-3 px-4 truncate max-w-[300px]">
          <span v-tooltip="item.browser_agent">
            {{ item.browser_agent ? item.browser_agent : "-" }}
          </span>
        </td>
        <td
          class="whitespace-nowrap py-3 px-4 truncate sm:max-w-40 sm:min-w-20 sm:pl-14 sm:text-center text-nowrap"
        >
          {{ item.created_at ? item.created_at : "-" }}
        </td>
      </tr>
      <template #pagination>
        <div
          v-if="pagination.total > 10"
          :class="[
            pagination.total > 10 ? 'justify-between' : 'justify-end',
            'sm:flex gap-3 py-4 px-4',
          ]"
        >
          <div v-if="pagination.total > 10">
            <Perpage v-model="per_page" @changePage="handlePerPageChange" />
          </div>
          <div v-if="login.length > 0" class="mt-5 sm:mt-0">
            <Pagination
              :pagination="pagination"
              @page-change="handlePageChange"
            />
          </div>
        </div>
      </template>
    </Table>
    <template v-else>
      <TableSkeleton :heads="3" v-if="refreshing" />
      <Table :head="thead" v-else>
        <tr>
          <td colspan="3" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? "Please wait..." : "No Login History Found" }}
          </td>
        </tr>
      </Table>
    </template>
  </div>
</template>

<script>
export default {
  name: "LoginHistory",

  data() {
    return {
      breadcrumb: {
        // title: "User",
        icon: "groups",
        pages: [{ name: "Login History" }],
      },
      refreshing: false,
      openConfirmation: false,
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      per_page: 10,
      thead: [
        { title: "IP Address", classes: "text-nowrap pl-5" },
        { title: "Browser Agent", classes: "text-nowrap " },
        {
          title: "Date & Time ",
          classes: "text-nowrap  sm:text-center",
        },
      ],
      login: [],
    };
  },
  methods: {
    async fatchloginHistory(page = 1) {
      const id = this.$route.params.user;
      this.refreshing = true;
      let url = `/admin/users/${id}/login-history?page=${page}&per_page=${this.per_page}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.login = data.logins.data;
          this.pagination = {
            current_page: data.logins.current_page,
            last_page: data.logins.last_page,
            per_page: data.logins.per_page,
            total: data.logins.total,
            next_page_url: data.logins.next_page_url,
            prev_page_url: data.logins.prev_page_url,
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
      this.fatchloginHistory(newPage);
    },
    handlePerPageChange() {
      this.fatchloginHistory(1);
    },
  },
  mounted() {
    this.fatchloginHistory();
    this.$emit("pass-breadcrumb", this.breadcrumb);
  },
};
</script>
