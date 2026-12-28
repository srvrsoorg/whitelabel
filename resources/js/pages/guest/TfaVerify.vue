<template>
  <GuestCard icon="verified_user" :title="$t('Two Factor Authentication')" :text="intro">
    <form class="mt-6 space-y-5" action="javascript:void(0)" @submit="verifyCode()">
      <v-otp-input
        v-if="!useBackupcode"
        ref="otpInput"
        class="mx-auto"
        input-classes="otp-input"
        separator=" "
        inputType="letter-numeric"
        :inputmode="byEmail ? 'text' : 'numeric'"
        :num-inputs="6"
        v-model:value="code"
        @on-complete="verifyCode()"
        :should-auto-focus="true"
        :should-focus-order="true"
      />
      <GuestField v-else v-model="code" name="code" :label="$t('Enter Backup Code')" :required="false" autocomplete="off" autofocus />
      <Button :disabled="processing || (useBackupcode ? !code : code.length < 6)" class="w-full">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : $t("Confirm") }}
      </Button>
    </form>
    <div class="mt-5 space-y-2 text-center text-sm text-muted-fg">
      <button v-if="byEmail" type="button" class="guest-link disabled:cursor-not-allowed disabled:opacity-50" :disabled="resendProcessing || timer != 60" @click="resendCode()">
        {{ resendProcessing ? $t("Please wait...") : $t("Resend Code") + (timer != 60 ? ` (${timer})` : "") }}
      </button>
      <p class="text-balance">
        <i18n-t v-if="!useBackupcode" keypath="If you're unable to receive a security code, use one of your {link}." tag="span" scope="global">
          <template #link><button type="button" class="guest-link" @click="switchTo(true)">{{ $t("backup codes") }}</button></template>
        </i18n-t>
        <i18n-t v-else keypath="Do you have a {link}?" tag="span" scope="global">
          <template #link><button type="button" class="guest-link" @click="switchTo(false)">{{ $t("verification code") }}</button></template>
        </i18n-t>
      </p>
    </div>
    <template #foot>
      <router-link :to="{ name: 'login' }" class="guest-link inline-flex items-center gap-1.5">
        <Icon name="back" /> {{ $t("Back to login") }}
      </router-link>
    </template>
  </GuestCard>
</template>

<script>
import { useAuthStore } from "@/store/auth";
import { mapState, mapActions } from "pinia";
import VOtpInput from "vue3-otp-input";
import GuestField from "@/components/layout/GuestField.vue";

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
    GuestField,
  },
  computed: {
    ...mapState(useAuthStore, ["user", "login_token"]),
    byEmail() {
      return !this.useBackupcode && this.user && !this.user.google2fa_enable;
    },
    intro() {
      if (this.useBackupcode || !this.user) return null;
      return this.byEmail
        ? this.$t("Please enter the 6-character code sent to {email}", { email: this.user.email })
        : this.$t("Enter the 6-digit code from your authenticator app.");
    },
  },
  mounted() {
    this.startTimer();
  },
  methods: {
    ...mapActions(useAuthStore, ["setAccessToken", "setAuthenticated", "setUser", "setIsAdmin"]),
    switchTo(backup) {
      this.useBackupcode = backup;
      this.code = "";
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
      if (this.processing) return;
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
          // Full boxes would send the next code after every single key.
          this.$refs.otpInput?.clearInput();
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
