 <template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex gap-3 justify-between items-center">
    <h1 class="text-2xl text-foreground font-semibold tracking-tight">{{ $t("Login History") }}</h1>
    <RefreshButton :loading="refreshing" @click="loginHistory(pagination.current_page)" />
  </div>
  <div class="h-full mt-5">
    <Table :head="thead" v-if="login.length > 0" :busy="refreshing" :bodyPadding="'px-5'">
      <tr
        class="hover:bg-muted/50"
        v-for="item in login"
        :key="item"
      >
        <td class="whitespace-nowrap text-left py-3 px-4 pl-5">
          {{ item.ip }}
        </td>
        <td class="whitespace-nowrap py-3 px-4 truncate max-w-[300px]">
          <span v-tooltip="item.browser_agent" class="">
            {{ item.browser_agent ? item.browser_agent : "-" }}
          </span>
        </td>
        <td
          class="whitespace-nowrap py-3 px-4"
        >
          {{ formatDate(item.created_at) }}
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
            {{ refreshing ? $t("Please wait...") : $t("No logins found") }}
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
        // title: "Account",
        icon: "account_box",
        pages: [{ name: "Account" },{ name: "Login History" }],
      },
      login: [],
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      refreshing: false,
      per_page: 10,
      thead: [
        {
          title: "IP Address",
          classes: "text-nowrap  pl-5",
        },
        {
          title: "Browser Agent",
          classes: "text-nowrap",
        },
        {
          title: "Date & Time",
          classes: "text-nowrap",
        },
      ],
    };
  },

  methods: {
    async loginHistory(page = 1) {
      this.refreshing = true;
      let url = `/login-history?page=${page}&per_page=${this.per_page}`;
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
    handlePerPageChange() {
      this.loginHistory(1);
    },
    handlePageChange(newPage) {
      this.loginHistory(newPage);
    },
  },
  mounted() {
    this.loginHistory();
  },
};
</script>
