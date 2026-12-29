<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <h1 class="text-2xl font-semibold tracking-tight">{{ $t("SMTP") }}</h1>
  <section class="panel mt-5">
    <div class="panel-head head-row">
      <span class="icon-tile"><Icon name="mail" :size="18" /></span>
      <div class="head-text min-w-0">
        <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Mail Server") }}</h2>
        <p class="text-sm text-muted-fg">{{ $t("The server that sends the emails of this panel.") }}</p>
      </div>
    </div>
    <div class="grid gap-x-6 gap-y-5 p-5 sm:grid-cols-4">
      <div v-for="field in fields" :key="field.key" :class="field.half ? '' : 'sm:col-span-2'">
        <label :for="field.key" class="required block text-sm font-medium">{{ $label(field.label) }}</label>
        <input
          :id="field.key"
          v-model="smtp[field.key]"
          :type="field.type ?? 'text'"
          :name="field.key"
          :placeholder="field.placeholder"
          class="field mt-1.5"
          @wheel="$event.target.blur()"
        />
        <small :id="`${field.key}_message`" class="error_message text-xs text-danger"></small>
      </div>
    </div>
    <div class="panel-foot">
      <Button type="button" variant="neutral" :disabled="process" @click="sendMail">
        <Icon v-if="process" name="spinner" class="animate-spin" />
        {{ process ? $t("Please wait...") : $t("Send Test Mail") }}
      </Button>
      <Button @click="openUpdateSMTP"> {{ $t("Save Settings") }} </Button>
    </div>
  </section>

  <Confirmation
    :show="openConfirmation"
    :showLoader="showLoader"
    :confirmationTitle="$t('Update SMTP')"
    :btnBgColor="'bg-warning'"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="saveData"
    @closeModal="closeModal"
  >
    <template #icon>
      <span class="inline-flex text-warning"><Icon name="mail" :size="18" /></span>
    </template>
    <template #content>
      <div class="mb-5 text-sm font-medium flex gap-3">
        <div>
          <span
            class="inline-flex bg-warning/10 text-warning rounded-full p-0.5 flex items-center"
          ><Icon name="check" :size="20" /></span>
        </div>
        <span>
          {{ $t("The changes apply immediately. Please check them carefully.") }}
        </span>
      </div>
      <div class="my-5 text-sm font-medium flex gap-3">
        <div>
          <span
            class="inline-flex bg-warning/10 text-warning rounded-full p-0.5 flex items-center"
          ><Icon name="check" :size="20" /></span>
        </div>
        <span>
          {{ $t("We recommend sending a test email before you update the settings.") }}
        </span>
      </div>
    </template>
  </Confirmation>
</template>

<script>
export default {
  name: "SMTP",
  data() {
    return {
      breadcrumb: {
        // title: "Integrations",
        icon: "rule_settings",
        pages: [
          {
            name: "Integrations",
          },
          { name: "SMTP" }],
      },
      loading: true,
      processing: false,
      openConfirmation: false,
      showLoader: false,
      process: false,
      smtp: {
        username: "",
        password: "",
        from_name: "",
        from_email: "",
        host: "",
        port: "",
        encryption: "",
      },
    };
  },
  computed: {
    fields() {
      return [
        { key: "host", label: "Host", placeholder: "sandbox.smtp.mailtrap.io" },
        { key: "port", label: "Port", placeholder: "2525", type: "number", half: true },
        { key: "encryption", label: "Encryption", placeholder: "tls", half: true },
        { key: "username", label: "Username", placeholder: "cyseFKDCsueSKJFHRfjrfk" },
        { key: "password", label: "Password", placeholder: "********", type: "password" },
        { key: "from_name", label: "From Name", placeholder: this.$t("Your company name") },
        { key: "from_email", label: "From Email", placeholder: "noreply@example.com" },
      ];
    },
  },
  methods: {
    openUpdateSMTP() {
      this.openConfirmation = true;
    },
    closeModal() {
      this.openConfirmation = false;
      this.showLoader = false;
    },

    async fetchSMTP() {
      await this.$axios
        .get("/admin/smtp")
        .then(({ data }) => {
          if (data.smtp !== null) {
            this.smtp = data.smtp;
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
    async saveData() {
      this.showLoader = true;
      this.hideError();
      await this.$axios
        .post("/admin/smtp", this.smtp)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.fetchSMTP();
          this.closeModal();
        })
        .catch(({ response }) => {
          if (response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
          }
          this.closeModal();
        });
    },
    async sendMail() {
      this.process = true;
      await this.$axios
        .get("/admin/smtp/testMail")
        .then(({ data }) => {
          this.$toast.success(data.message);
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.process = false;
        });
    },
  },
  async mounted() {
    await this.fetchSMTP();
    this.loading = false;
  },
};
</script>
