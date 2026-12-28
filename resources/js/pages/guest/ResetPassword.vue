<template>
  <GuestCard :title="$t('Set New Password')" :text="$t('Your new password must be different from your old one.')">
    <form class="mt-6 space-y-5" action="javascript:void(0)" @submit="resetPassword()">
      <GuestField v-model="user.password" name="password" type="password" :label="$t('New Password')" :placeholder="$t('Enter Password')" :hint="$t('8 to 32 characters, with a capital letter, a number and one of these: {characters}', { characters: '@$!%*?&._+-' })" autocomplete="new-password" autofocus />
      <GuestField v-model="user.password_confirmation" name="password_confirmation" type="password" :label="$t('Confirm Password')" :placeholder="$t('Enter Confirm Password')" autocomplete="new-password" />
      <Button :disabled="processing" class="w-full">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : $t("Save Password") }}
      </Button>
    </form>
    <template #foot>
      <router-link :to="{ name: 'login' }" class="guest-link inline-flex items-center gap-1.5">
        <Icon name="back" /> {{ $t("Back to login") }}
      </router-link>
    </template>
  </GuestCard>
</template>

<script>
import GuestField from "@/components/layout/GuestField.vue";

export default {
  components: { GuestField },
  data() {
    return {
      user: {
        token: this.$route.params.token,
        password: "",
        password_confirmation: "",
      },
      processing: false,
    };
  },
  methods: {
    async resetPassword() {
      this.hideError();
      this.processing = true;

      await this.$axios
        .post("/reset-password", this.user)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.$router.push({
            name: "login",
          });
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
