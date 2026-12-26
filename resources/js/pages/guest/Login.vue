<template>
  <GuestCard>
      <h2 class="text-2xl font-semibold tracking-tight">{{ $t("Log In") }}</h2>
      <p class="text-muted-fg text-sm mt-1">
        {{ $t("Log in to {name}", { name: app_name }) }}
      </p>
      <form class="mt-5" action="javascript:void(0)" @submit="login()">
        <div>
          <label for="email" class="block text-sm text-foreground required font-medium"
          >{{ $t("Email") }}</label
        >
          <div class="mt-1">
            <input
              id="email"
              name="email"
              type="email"
              :placeholder="$t('Enter Email')"
              v-model="email"
              class="field"
            />
            <small
              id="email_message"
              class="error_message text-danger"
            ></small>
          </div>
        </div>
        <div class="mt-5">
          <label
          for="password"
          class="block text-sm text-foreground required font-medium"
          >{{ $t("Password") }}</label
        >
          <div class="mt-1">
            <div class="relative">
              <input
                id="password"
                name="password"
                :type="showPassword ? 'text' : 'password'"
                :placeholder="$t('Enter Password')"
                v-model="password"
                :class="{ 'tracking-widest': !showPassword }"
                class="field placeholder:tracking-normal"
              />
              <PasswordVisibility
                :showPassword="showPassword"
                @toggle="showPassword = !showPassword"
              />
            </div>
            <small
              id="password_message"
              class="error_message text-danger"
            ></small>
          </div>
        </div>
        <div class="text-end mt-6">
          <Button
            :disabled="processing" class="w-full">
            <Icon v-if="processing" name="spinner" class="animate-spin" />
            {{ processing ? $t("Please wait...") : $t("Log In") }}
          </Button>
        </div>
      </form>
      <div class="flex items-center justify-center mt-4" v-if="smtpComplete">
        <div class="text-sm leading-6">
          <router-link
            :to="{ name: 'forgotPassword' }"
            class="text-brand-text"
          >
            {{ $t("Forgot your password?") }}
          </router-link>
        </div>
      </div>
      <div class="flex items-center justify-center mt-2" v-if="allowRegistration">
        <div class="text-center text-sm leading-6 text-muted-fg">
          <span class="mr-1">{{ $t("Don't have an account?") }}</span>
          <router-link
            :to="{ name: 'register' }"
            class="whitespace-nowrap text-brand-text font-medium"
          >
            {{ $t("Register") }}
          </router-link>
        </div>
      </div>
  </GuestCard>
</template>

<script>
import { mapActions, mapState } from "pinia";
import { useAuthStore } from "@/store/auth";
import { useSetupStore } from "@/store/setup";
export default {
  data() {
    return {
      allowRegistration: import.meta.env.VITE_ALLOW_REGISTRATION !== 'false',
      email: "",
      password: "",
      processing: false,
      showPassword: false,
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
