<template>
  <PageLoading v-if="loading" />
  <section class="panel mt-5">
    <div :class="['flex items-start gap-4 p-5', { 'border-b border-line': tfa }]">
      <span class="icon-tile"><Icon name="verified_user" :size="18" /></span>
      <div class="min-w-0 flex-1 space-y-1">
        <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Two Factor Authentication") }}</h2>
        <p class="text-sm text-muted-fg">
          <i18n-t keypath="Two-Factor Authentication is {status}" tag="span" scope="global"><template #status><span :class="['skel font-medium', tfa ? 'text-success' : 'text-danger']">{{ tfa ? $t("Enabled.") : $t("Disabled.") }}</span></template></i18n-t>
        </p>
      </div>
      <Switch
        v-model="tfa"
        :aria-label="$t('Two Factor Authentication')"
        @click="toggleTwoFa"
        :class="[
          tfa ? 'bg-brand' : 'bg-field',
          'skel relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer items-center rounded-full border-2 border-transparent transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-brand',
        ]"
      >
        <span
          aria-hidden="true"
          :class="[
            tfa ? 'translate-x-5' : 'translate-x-0',
            'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow transition',
          ]"
        />
      </Switch>
    </div>
    <div v-if="tfa" class="p-5">
      <div class="grid gap-5 xl:grid-cols-3">
        <div class="rounded-2xl border border-line p-5 xl:col-span-2">
          <ul class="grid grid-cols-1 gap-3 xs:grid-cols-2 sm:grid-cols-3">
            <li
              v-for="(code, key) in backupCodes"
              :key="key"
              :class="[
                code.used ? 'bg-danger/10 text-danger' : 'bg-success/10 text-success',
                'rounded-sm px-3 py-1.5 text-center font-mono text-sm',
              ]"
            >
              {{ showCodes ? code.backup_code : "********" }}
            </li>
          </ul>
          <div class="mt-5 flex flex-wrap gap-2 border-t border-line pt-5">
            <button type="button" class="btn btn-neutral" @click="showCodes = !showCodes">
              <Icon :name="showCodes ? 'visibility_off' : 'visibility'" /> {{ showCodes ? $t("Hide Codes") : $t("Show Codes") }}
            </button>
            <button type="button" class="btn btn-neutral" @click="saveCodeFile"><Icon name="download" /> {{ $t("Download") }}</button>
            <button type="button" class="btn btn-neutral" @click="copyCodes"><Icon name="copy" /> {{ $t("Copy") }}</button>
            <button type="button" class="btn btn-neutral" :disabled="isSendingBackupCodeMail" @click="sendBackupCodesMail">
              <Icon name="mail" /> {{ $t("Send by Email") }}
            </button>
            <button type="button" class="btn btn-neutral" :disabled="regenerateCode" @click="regenerateBackupCode">
              <Icon name="refresh" /> {{ $t("Regenerate Codes") }}
            </button>
          </div>
        </div>
        <dl class="divide-y divide-line rounded-2xl border border-line px-5 py-2 text-sm">
          <div
            v-for="item in [
              { label: 'Generated On', value: generated_at.date ? formatDate(`${generated_at.date} ${generated_at.time}`) : '-' },
              { label: 'Codes Used', value: backup_code.used },
              { label: 'Codes Available', value: backup_code.available },
            ]"
            :key="item.label"
            class="flex justify-between gap-4 py-3"
          >
            <dt class="text-muted-fg">{{ $t(item.label) }}</dt>
            <dd class="font-medium">{{ item.value }}</dd>
          </div>
        </dl>
      </div>
    </div>
  </section>
</template>

<script>
import { Switch } from "@headlessui/vue";

export default {
  props: ["userData", "loading"],
  data() {
    return {
      breadcrumb: {
        // title: "User",
        icon: "groups",
        pages: [{ name: "Security" }],
      },
      tfa: false,
      backupCodes: [],
      generated_at: {},
      regenerateCode: false,
      isSendingBackupCodeMail: false,
      showCodes: false,
      backup_code: {
        used: 0,
        available: 0,
      },
    };
  },
  components: {
    Switch,
  },
  watch: {
    userData: {
      handler(val) {
        this.tfa = val.two_fa_enable;
        if (this.tfa) {
          this.getBackupCode();
        }
      },
    },
  },
  created() {
    if (this.userData) {
      this.tfa = this.userData.two_fa_enable;
      if (this.tfa) {
        this.getBackupCode();
      }
    }
    this.$emit("pass-breadcrumb", this.breadcrumb);
  },
  methods: {
    async toggleTwoFa() {
      await this.$axios
        .patch(`/admin/users/${this.$route.params.user}/toggle-two-fa`)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.$emit("refresh-user");

          if (data.two_fa) {
            this.getBackupCode();
          }
        })
        .catch(({ response: { data } }) => {
          this.$toast.error(data.message);
        });
    },
    async getBackupCode() {
      await this.$axios
        .get(`/admin/users/${this.$route.params.user}/backup-codes`)
        .then(({ data }) => {
          this.setBackupData(data);
        })
        .catch(({ response: { data } }) => {
          this.$toast.error(data.message);
        });
    },
    setBackupData(data) {
      this.backupCodes = data.backup_codes;
      this.generated_at.date = data.generated_at.date;
      this.generated_at.time = data.generated_at.time;
      this.backup_code.used = data.used;
      this.backup_code.available = data.available;
    },
    async regenerateBackupCode() {
      this.regenerateCode = true;
      await this.$axios
        .get(`/admin/users/${this.$route.params.user}/regenerate-backup-codes`)
        .then(({ data }) => {
          this.setBackupData(data.data);
          this.$toast.success(data.message);
        })
        .catch(({ response: { data } }) => {
          this.$toast.error(data.message);
        })
        .finally(() => {
          this.regenerateCode = false;
        });
    },
    copyCodes() {
      var $temp = $("<textarea>");
      $("body").append($temp);

      var suffix = "\n";
      var code = "";
      var codeLength = this.backupCodes.length;
      $.each(this.backupCodes, function (index, codeRow) {
        if (index + 1 == codeLength) {
          suffix = "";
        }
        code = code + `${codeRow.backup_code}${suffix}`;
      });

      $temp.val(code).select();
      document.execCommand("copy");
      $temp.remove();
      this.$toast.success(this.$t("Copied to clipboard!"));
    },
    saveCodeFile() {
      var code = "";
      $.each(this.backupCodes, function (row, codeRow) {
        code = code + `${codeRow.backup_code} \n`;
      });
      var blob = new Blob([code], { type: "text/plain;charset=utf-8" });
      var atag = document.createElement("a");
      atag.href = URL.createObjectURL(blob);
      atag.download = "backup-codes.txt";
      atag.click();
    },
    async sendBackupCodesMail() {
      this.isSendingBackupCodeMail = true;
      await this.$axios
        .get(`/admin/users/${this.$route.params.user}/send-backup-codes`)
        .then(({ data }) => {
          this.$toast.success(data.message);
        })
        .catch(({ response: { data } }) => {
          this.$toast.error(data.message);
        })
        .finally(() => {
          this.isSendingBackupCodeMail = false;
        });
    },
  },
};
</script>
