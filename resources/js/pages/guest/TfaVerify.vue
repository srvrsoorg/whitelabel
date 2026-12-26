<template>
  <GuestCard>
      <div class="flex items-center gap-3">
        <span class="icon-tile"><Icon name="verified_user" :size="18" /></span>
        <h2 class="text-xl font-semibold tracking-tight">{{ $t("Two Factor Authentication") }}</h2>
      </div>
      <p class="text-muted-fg text-sm mt-3 font-normal" v-if="user">
        {{ $t("You're logging in as") }}
      </p>
      <p class="text-muted-fg text-sm font-bold mt-0.5">
        {{ user ? user.email : "" }}
      </p>
      <form class="mt-5" action="javascript:void(0)" @submit="verifyCode()">
        <div>
          <div class="flex justify-between">
            <label
              for="code"
              class="block text-sm text-foreground font-medium"
            >
              {{ useBackupcode ? $t("Enter Backup Code") : $t("Enter Verification Code") }}
            </label>
            <button
              v-if="!useBackupcode && user && !user.google2fa_enable"
              type="button"
              class="text-brand-text text-sm disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="resendProcessing || timer != 60"
              @click="resendCode()"
            >
              {{
                resendProcessing
                  ? $t("Please wait...")
                  : $t("Resend Code") + (timer != 60 ? ` (${timer})` : "")
              }}
            </button>
          </div>
          <div class="form-group mt-3">
            <v-otp-input
              v-if="!useBackupcode"
              ref="otpInput"
              input-classes="otp-input"
              :conditionalClass="['one', 'two', 'three', 'four']"
              separator=" "
              inputType="letter-numeric"
              :num-inputs="6"
              v-model:value="code"
              @on-complete="verifyCode()"
              :should-auto-focus="true"
              :should-focus-order="true"
            />
            <input
              v-else
              type="text"
              class="field"
              v-model="code"
            />
            <small class="text-danger error-message" id="code_error"></small>
          </div>
        </div>
        <p
          class="text-xs text-muted-fg mt-2 inline-block"
          v-if="!useBackupcode && user && !user.google2fa_enable"
        >
          {{ $t("Please enter the 6-digit code sent to {email}", { email: user.email }) }}
        </p>
        <p
          class="text-xs text-muted-fg mt-2"
          v-else-if="!useBackupcode && user && user.google2fa_enable"
        >
          {{ $t("Enter the 6-digit code from your authenticator app.") }}
        </p>
        <p class="text-xs text-muted-fg mt-2" v-else>
          {{ $t("Enter one of the backup codes") }}
        </p>
        <Button :disabled="processing || code == ''" class="w-full mt-3">
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{ processing ? $t("Please wait...") : $t("Confirm") }}
        </Button>
        <div class="mt-2 text-xs text-muted-fg" v-if="!useBackupcode">
          <i18n-t keypath="If you're unable to receive a security code, use one of your {link}." tag="span" scope="global">
            <template #link>
              <button type="button" class="text-brand-text" @click="useBackupcode = true; code = '';">{{ $t("backup codes") }}</button>
            </template>
          </i18n-t>
        </div>
        <p class="mt-2 text-xs text-muted-fg" v-else>
          <i18n-t keypath="Do you have a {link}?" tag="span" scope="global">
            <template #link>
              <button type="button" class="text-brand-text" @click="useBackupcode = false">{{ $t("verification code") }}</button>
            </template>
          </i18n-t>
        </p>
      </form>
  </GuestCard>
</template>

<script>
import { useAuthStore } from "@/store/auth";
import { mapState, mapActions } from "pinia";
import VOtpInput from "vue3-otp-input";

export default {
  data() {
    return {
      timer: 60,
      code: "",
      useBackupcode: false,
      resendProcessing: false,
      processing: false,
    };
  },
  components: {
    VOtpInput,
  },
  computed: {
    ...mapState(useAuthStore, ["user", "login_token"]),
  },
  mounted() {
    this.startTimer();
  },
  methods: {
    ...mapActions(useAuthStore, ["setAccessToken", "setAuthenticated", "setUser", "setIsAdmin"]),
    complete(e) {
      if (e) {
        this.verifyCode();
      }
    },
    startTimer() {
      let app = this;
      var interval = setInterval(function () {
        app.timer = app.timer - 1;
        if (app.timer === 0) {
          app.timer = 60;
          clearInterval(interval);
        }
      }, 1000);
    },
    async verifyCode() {
      this.processing = true;
      await this.$axios
        .post(`/two-fa/verify`, {
          login_token: this.login_token,
          code: this.code,
        })
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.setUser(data.user);
          this.setIsAdmin(data.user.is_admin);
          this.setAccessToken(data.token);
          this.setAuthenticated(true);
          this.$router.push("/");
        })
        .catch(({ response: { data } }) => {
          this.processing = false;
          this.$toast.error(data.message);
        });
    },
    async resendCode() {
      this.resendProcessing = true;
      await this.$axios
        .post(`/two-fa/resend`, {
          login_token: this.login_token,
        })
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.startTimer();
        })
        .catch(({ response: { data } }) => {
          this.$toast.error(data.message);
        })
        .finally(() => {
          this.resendProcessing = false;
        });
    },
  },
};
</script>
