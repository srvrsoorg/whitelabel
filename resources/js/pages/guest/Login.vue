<template>
  <GuestCard :title="$t('Welcome back')">
    <form class="mt-6 space-y-5" action="javascript:void(0)" @submit="login()">
      <GuestField v-model="email" name="email" type="email" :label="$t('Email')" :placeholder="$t('Enter Email')" autocomplete="username" autofocus />
      <div>
        <GuestField v-model="password" name="password" type="password" :label="$t('Password')" :placeholder="$t('Enter Password')" autocomplete="current-password" />
        <p v-if="smtpComplete" class="mt-2 text-right text-sm">
          <router-link :to="{ name: 'forgotPassword' }" class="guest-link">{{ $t("Forgot your password?") }}</router-link>
        </p>
      </div>
      <Button :disabled="processing" class="w-full">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : $t("Log In") }}
      </Button>
    </form>
    <template v-if="allowRegistration" #foot>
      {{ $t("Don't have an account?") }}
      <router-link :to="{ name: 'register' }" class="guest-link whitespace-nowrap">{{ $t("Register") }}</router-link>
    </template>
  </GuestCard>
</template>

<script>
import { mapActions, mapState } from "pinia";
import { useAuthStore } from "@/store/auth";
import { useSetupStore } from "@/store/setup";
import GuestField from "@/components/layout/GuestField.vue";

export default {
  components: { GuestField },
  data() {
    return {
      allowRegistration: import.meta.env.VITE_ALLOW_REGISTRATION !== 'false',
      email: "",
      password: "",
      processing: false,
    };
  },
  computed: {
    ...mapState(useSetupStore, ["smtpComplete"]),
  },
  methods: {
    ...mapActions(useAuthStore, [
      "setAuthenticated",
      "setAccessToken",
      "setLoginToken",
      "setUser",
      "setIsAdmin",
    ]),
    async login() {
      this.hideError();
      this.processing = true;

      await this.$axios
        .post("/login", {
          email: this.email,
          password: this.password,
        })
        .then(({ data }) => {
          this.setUser(data.user);

          if (data.user.two_fa_enable) {
            this.setLoginToken(data.login_token);
            this.$router.push({
              name: "Tfa",
            });
          } else {
            this.$toast.success(data.message);
            this.setIsAdmin(data.user.is_admin);
            this.setAccessToken(data.token);
            this.setAuthenticated(true);
            this.$router.push("/");
          }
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
          this.processing = false;
        });
    },
  },
};
</script>
