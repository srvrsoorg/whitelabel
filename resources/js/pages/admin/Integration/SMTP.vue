<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <p class="text-2xl font-semibold tracking-tight text-foreground">{{ $t("SMTP") }}</p>

  <div class="panel mt-5 pb-4">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="mail" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("SMTP") }}</h2>
    </div>

    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              class="font-medium sm:text-nowrap text-sm required"
              >{{ $t("Username") }}</label
            >
          </div>
          <div>
            <input
              v-model="smtp.username"
              type="text"
              name="Username"
              id="username"
              placeholder="cyseFKDCsueSKJFHRfjrfk"
              class="field"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="username_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              class="block font-medium text-sm required"
              >{{ $t("Password") }}</label
            >
          </div>
          <div>
            <input
              v-model="smtp.password"
              type="password"
              name="password"
              id="password"
              placeholder="********"
              class="field"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="password_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              class="font-medium sm:text-nowrap text-sm required"
              >{{ $t("Host") }}</label
            >
          </div>
          <div>
            <input
              v-model="smtp.host"
              type="text"
              name="host"
              id="host"
              placeholder="sandbox.smtp.mailtrap.io"
              class="field"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="host_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              class="block font-medium text-sm required"
              >{{ $t("Port") }}</label
            >
          </div>
          <div>
            <input
              v-model="smtp.port"
              onwheel="this.blur()"
              type="number"
              name="Port"
              id="port"
              placeholder="2525"
              class="field"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="port_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>
    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              class="font-medium sm:text-nowrap text-sm required"
              >{{ $t("From Name") }}</label
            >
          </div>
          <div>
            <input
              v-model="smtp.from_name"
              type="text"
              name="fromname"
              id="from_name"
              class="field"
              :placeholder="$t('Your company name')"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div class="pb-2"></div>
          <div>
            <small
              id="from_name_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              class="font-medium sm:whitespace-nowrap text-sm required"
              >{{ $t("From Email") }}</label
            >
          </div>
          <div>
            <input
              v-model="smtp.from_email"
              type="text"
              name="email"
              id="from_email"
              class="field"
              placeholder="noreply@example.com"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="from_email_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>

    <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
      <div>
        <div class="space-y-1.5">
          <div>
            <label
              class="block font-medium text-sm required"
              >{{ $t("Encryption") }}
            </label>
          </div>
          <div>
            <input
              v-model="smtp.encryption"
              type="text"
              name="encryption"
              id="encryption"
              class="field"
              placeholder="tls"
            />
          </div>
        </div>
        <div class="space-y-1.5">
          <div>
            <small
              id="encryption_message"
              class="text-danger error_message text-xs"
            ></small>
          </div>
        </div>
      </div>
    </div>

    <div class="flex flex-wrap justify-end items-center gap-4 px-5 pt-5">
      <Button @click="openUpdateSMTP"> {{ $t("Save Settings") }} </Button>
      <Button :disabled="process" @click="sendMail">
        <Icon v-if="process" name="spinner" class="animate-spin" />
        {{ process ? $t("Please wait...") : $t("Send Test Mail") }}
      </Button>
    </div>
  </div>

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
      <span class="text-muted-fg text-sm"
        >{{ $t("Are you sure you want to update the SMTP settings?") }}
      </span>
      <div class="my-5 text-sm font-medium flex gap-3">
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
