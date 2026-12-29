<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Security") }}</h1>
  <section class="panel mt-5">
    <div :class="['head-row flex items-center gap-x-3 gap-y-2 p-5 sm:gap-4', { 'border-b border-line': tfa && !loading }]">
      <span class="icon-tile"><Icon name="verified_user" :size="18" /></span>
      <div class="head-text min-w-0 flex-1 sm:space-y-1">
        <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Two Factor Authentication") }}</h2>
        <p class="max-w-3xl text-sm text-muted-fg">
          {{ $t("When this is on, you get a code by email each time you log in. To use an app instead, turn it on and open the \"Authenticator App\" tab.") }}
        </p>
      </div>
      <Switch
        :model-value="tfa"
        :disabled="loading || saving"
        :aria-label="$t('Two Factor Authentication')"
        @update:model-value="toggleTwoFa"
        :class="[
          tfa ? 'bg-brand' : 'bg-field',
          { skeleton: loading },
          'relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer items-center rounded-full border-2 border-transparent transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-brand',
        ]"
      >
        <span
          v-if="!loading"
          aria-hidden="true"
          :class="[
            tfa ? 'translate-x-5' : 'translate-x-0',
            'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow transition',
          ]"
        />
      </Switch>
    </div>
    <div v-if="tfa && !loading" class="p-5">
      <div class="mb-5 flex flex-wrap gap-1 rounded-lg bg-muted p-1 sm:w-fit" role="tablist">
        <button
          v-for="tab in tabs"
          :key="tab.name"
          type="button"
          role="tab"
          :aria-selected="currentTab == tab.value"
          :class="[
            'flex-auto rounded-md px-1.5 py-1.5 text-[13px] font-medium transition-colors sm:px-3 sm:text-sm',
            currentTab == tab.value ? 'bg-card text-foreground shadow-card' : 'text-muted-fg hover:text-foreground',
          ]"
          @click="currentTab = tab.value"
        >
          {{ $label(tab.name) }}
        </button>
      </div>
      <template v-if="currentTab == 'recovery_code'">
        <p class="mb-5 rounded-lg border border-warning/25 bg-warning/5 px-4 py-3 text-sm">
          <span class="font-medium">{{ $t("Note:") }}</span>
          {{ $t("If you can't get a code, log in with one of these backup codes. Each code works once. Keep them in a safe place.") }}
        </p>
        <div class="grid gap-5 xl:grid-cols-3">
          <div class="rounded-2xl border border-line p-4 sm:p-5 xl:col-span-2">
            <ul class="grid grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-3">
              <li
                v-for="(code, key) in backupCodes"
                :key="key"
                :class="[
                  code.used ? 'bg-danger/10 text-danger' : 'bg-success/10 text-success',
                  'rounded-sm px-1 py-1.5 text-center font-mono text-sm sm:px-3',
                ]"
              >
                {{ showCodes ? code.backup_code : "********" }}
              </li>
            </ul>
            <div class="mt-5 flex flex-wrap gap-2 border-t border-line pt-5 max-sm:[&>.btn]:flex-auto">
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
      </template>
      <div v-if="currentTab == 'authenticator_app'">
          <div class="rounded-lg border border-warning/25 bg-warning/5 px-4 py-3 text-sm">
            <p class="">
              <b class="font-medium">{{ $t("Note:") }}</b> {{ $t("If you set up Two-Factor Authentication through the app, you won't get OTPs sent to your email anymore.") }}
            </p>
          </div>
          
          <template v-if="!appOn">
            <p class="text-muted-fg text-sm mt-3 font-medium">
              {{ $t("Two-Factor Authentication adds an additional layer of security to the authentication process, making it harder for attackers to gain access to a person's devices or online accounts. Even if the victim's password is hacked, a password alone is not enough to pass the authentication check.") }}
            </p>
            <div class="grid md:grid-cols-2 grid-cols-1 gap-5">
              <div>
                <h5 class="mt-5 font-semibold">{{ $t("Step: 1") }}</h5>
                <p class="mt-1 text-sm text-muted-fg font-medium">
                  {{ $t("Scan this QR code with your authentication app:") }}
                </p>
                <div class="mt-3 w-fit rounded-lg bg-white p-3" v-html="authenticatorApp.qrCode"></div>
              </div>
              <div>
                <h5 class="mt-5 font-semibold">{{ $t("Step: 2") }}</h5>
                <p class="text-sm mt-1 text-muted-fg">
                  {{ $t("Enter the 6-digit code from the app to turn it on") }}
                </p>
                <div class="mt-4">
                  <div class="form-group">
                    <v-otp-input
                      ref="otpInput"
                      input-classes="otp-input"
                      :conditionalClass="['one', 'two', 'three', 'four']"
                      separator=" "
                      inputType="letter-numeric"
                      :num-inputs="6"
                      v-model:value="authenticatorApp.verify_code"
                      :should-auto-focus="true"
                      :should-focus-order="true"
                    />
                    <small
                      class="text-danger error-message"
                      id="verify_code_error"
                    ></small>
                  </div>
                </div>
                <div class="mt-5">
                  <Button
                    @click="toggleGoogle2fa(true)"
                    type="submit"
                    :disabled="authenticatorApp.processing">
                    <Icon v-if="authenticatorApp.processing" name="spinner" class="animate-spin" />
                    {{ authenticatorApp.processing ? $t("Please wait...") : $t("Enable") }}
                  </Button>
                </div>
              </div>
            </div>
          </template>

          <template v-if="appOn">
            <div
              class="mt-5 inline-block rounded-lg bg-success/10 px-4 py-3 text-sm text-success"
            >
              <p class="flex items-center gap-2">
                <Icon name="check_circle" />
                {{ $t("Two-Factor Authentication is currently activated on your account.") }}
              </p>
            </div>
            <div class="mt-4">
              <button
                type="submit"
                @click="toggleGoogle2fa(false)"
                :disabled="authenticatorApp.processing" class="btn btn-danger">
                <Icon v-if="authenticatorApp.processing" name="spinner" class="animate-spin" />
                {{ authenticatorApp.processing ? $t("Please wait...") : $t("Disable") }}
              </button>
            </div>
          </template>
        </div>
    </div>
  </section>

  <form class="panel mt-5" @submit.prevent="updatePassword('changePassword')">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="lock" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Change Password") }}</h2>
    </div>
    <div class="grid gap-x-6 gap-y-4 p-5 md:grid-cols-3">
      <div class="space-y-1.5">
        <label for="current_password" class="required text-sm font-medium">{{ $t("Current Password") }}</label>
        <div class="relative">
          <input
            id="current_password"
            v-model="ChangePassword.current_password"
            name="current_password"
            :type="oldPassword ? 'text' : 'password'"
            :placeholder="$t('Enter Current Password')"
            :class="{ 'tracking-widest': !oldPassword }"
            class="field pr-10 placeholder:tracking-normal"
          />
          <PasswordVisibility :showPassword="oldPassword" @toggle="oldPassword = !oldPassword" />
        </div>
        <small id="current_password_message" class="error_message text-xs text-danger"></small>
      </div>
      <div class="space-y-1.5">
        <label for="new_password" class="required text-sm font-medium">{{ $t("New Password") }}</label>
        <div class="relative">
          <input
            id="new_password"
            v-model="ChangePassword.new_password"
            name="new_password"
            :type="showNewPassword ? 'text' : 'password'"
            :placeholder="$t('Enter New Password')"
            :class="{ 'tracking-widest': !showNewPassword }"
            class="field pr-10 placeholder:tracking-normal"
          />
          <PasswordVisibility :showPassword="showNewPassword" @toggle="showNewPassword = !showNewPassword" />
        </div>
        <small id="new_password_message" class="error_message text-xs text-danger"></small>
      </div>
      <div class="space-y-1.5">
        <label for="new_password_confirmation" class="required text-sm font-medium">{{ $t("Confirm Password") }}</label>
        <div class="relative">
          <input
            id="new_password_confirmation"
            v-model="ChangePassword.new_password_confirmation"
            name="new_password_confirmation"
            :type="showNewConfirmPassword ? 'text' : 'password'"
            :placeholder="$t('Repeat the new password')"
            :class="{ 'tracking-widest': !showNewConfirmPassword }"
            class="field pr-10 placeholder:tracking-normal"
          />
          <PasswordVisibility :showPassword="showNewConfirmPassword" @toggle="showNewConfirmPassword = !showNewConfirmPassword" />
        </div>
        <small id="new_password_confirmation_message" class="error_message text-xs text-danger"></small>
      </div>
    </div>
    <div class="panel-foot">
      <Button type="button" variant="neutral" :disabled="changeProcess" @click="updatePassword('logout')">
        <Icon v-if="changeProcess" name="spinner" class="animate-spin" />
        {{ changeProcess ? $t("Please wait...") : $t("Change Password & Log Out") }}
      </Button>
      <Button :disabled="process">
        <Icon v-if="process" name="spinner" class="animate-spin" />
        {{ process ? $t("Please wait...") : $t("Change Password") }}
      </Button>
    </div>
  </form>
</template>

<script>
import { useAuthStore } from "@/store/auth";
import { mapState, mapActions } from "pinia";
import { Switch } from "@headlessui/vue";
import VOtpInput from "vue3-otp-input";

export default {
  name: "TwoFactorAuthentication",
  data() {
    return {
      breadcrumb: {
        // title: "Account",
        icon: "account_box",
        pages: [{ name: "Account" },{ name: "Security" }],
      },
      tabs: [
        { name: "Backup Codes", value: "recovery_code" },
        { name: "Authenticator App", value: "authenticator_app" },
      ],
      currentTab: "",
      loading: true,
      saving: false,
      process: false,
      backupCodes: [],
      generated_at: {},
      regenerateCode: false,
      isSendingBackupCodeMail: false,
      showCodes: false,
      backup_code: {
        used: 0,
        available: 0,
      },
      deleting: false,
      password: "",
      ChangePassword: {
        current_password: "",
        new_password: "",
        new_password_confirmation: "",
      },
      oldPassword: false,
      showNewConfirmPassword: false,
      showNewPassword: false,
      changeProcess: false,
      process: false,
      authenticatorApp: {
        verify_code: "",
        processing: false,
        qrCode: "",
      },
    };
  },
  computed: {
    ...mapState(useAuthStore, ["user"]),
    tfa() {
      return Boolean(this.user?.two_fa_enable);
    },
    appOn() {
      return Boolean(this.user?.google2fa_enable);
    },
  },
  components: {
    Switch,
    VOtpInput,
  },
  watch: {
    tfa: {
      handler(on) {
        if (!on) return;
        this.getBackupCode();
        this.getGoogle2FaQrCode();
      },
      immediate: true,
    },
  },
  async created() {
    // It may have been changed in another browser since this user was saved.
    await this.getUser();
    this.currentTab = this.appOn ? "authenticator_app" : "recovery_code";
    this.loading = false;
  },
  methods: {
    ...mapActions(useAuthStore, ["getUser", "authLogout"]),
    async toggleTwoFa(on) {
      this.saving = true;
      // The API switches to the other state, whatever it is, so check the current one first.
      if ((await this.getUser()) && this.tfa !== on) {
        await this.$axios
          .patch(`/toggle-two-fa`)
          .then(({ data }) => {
            this.$toast.success(data.message);
            this.user.two_fa_enable = data.two_fa;
            if (!data.two_fa) this.user.google2fa_enable = false;
          })
          .catch(({ response: { data } }) => {
            this.$toast.error(data.message);
          });
      }
      this.saving = false;
    },
    async getBackupCode() {
      await this.$axios
        .get(`/backup-codes`)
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
    async getGoogle2FaQrCode() {
      await this.$axios
        .get(`/qr-code`)
        .then(({ data }) => {
          this.authenticatorApp.qrCode = data.google2fa_url;
        })
        .catch(({ response: { data } }) => {
          this.$toast.error(data.message);
        });
    },
    async toggleGoogle2fa(on) {
      this.authenticatorApp.processing = true;
      if (!(await this.getUser()) || !this.tfa || this.appOn === on) {
        this.authenticatorApp.processing = false;
        return;
      }
      await this.$axios
        .post(`toggle-google-twofa`, {
          verify_code: this.authenticatorApp.verify_code,
        })
        .then(({ data }) => {
          this.authenticatorApp.verify_code = "";
          this.user.google2fa_enable = on;
          this.$toast.success(data.message);
        })
        .catch(({ response }) => {
          if (response !== undefined) {
            const { status, data } = response;
            if (status === 422) {
              this.displayError(data);
            } else {
              this.$toast.error(data.message);
            }
          }
        })
        .finally(() => {
          this.authenticatorApp.processing = false;
        });
    },
    async regenerateBackupCode() {
      this.regenerateCode = true;
      await this.$axios
        .get(`/regenerate-backup-codes`)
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
        .get(`/send-backup-codes`)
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
    updatePassword(apiType) {
      this.hideError();
      if (apiType === "changePassword") {
        this.process = true;
        this.$axios
          .patch(`/user/change-password`, this.ChangePassword)
          .then((response) => {
            this.$toast.success(response.data.message);
            this.ChangePassword.current_password = "";
            this.ChangePassword.new_password = "";
            this.ChangePassword.new_password_confirmation = "";
          })
          .catch((error) => {
            if (error.response) {
              if (error.response.status !== 422) {
                this.$toast.error(error.response.data.message);
              } else {
                this.displayError(error.response.data);
              }
            }
          })
          .finally(() => {
            this.process = false;
          });
      } else if (apiType === "logout") {
        this.changeProcess = true;
        this.$axios
          .patch("/user/change-password", this.ChangePassword)
          .then(({ data }) => {
            this.$toast.success(data.message);
            this.authLogout();
            this.$router.push({ name: "login" });
          })
          .catch((error) => {
            if (error.response) {
              if (error.response.status !== 422) {
                this.$toast.error(error.response.data.message);
              } else {
                this.displayError(error.response.data);
              }
            }
          })
          .finally(() => {
            this.changeProcess = false;
          });
      }
    },
  },
};
</script>
