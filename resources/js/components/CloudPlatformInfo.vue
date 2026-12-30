<template>
  <section class="panel mt-5 px-5 py-12 sm:px-6 sm:py-16">
    <div class="mx-auto max-w-md text-center">
      <span class="icon-tile mx-auto h-12 w-12"><Icon name="dns" :size="24" /></span>
      <h2 class="mt-4 text-balance text-lg font-semibold tracking-tight">
        {{ is_admin ? $t("Finish the setup to create servers") : $t("You can't create a server at the moment") }}
      </h2>
      <p class="mt-1.5 text-balance text-sm text-muted-fg">
        {{ is_admin ? $t("Your customers can't create servers either until both steps are done.") : $t("If you need a new server, please open a support ticket.") }}
      </p>
      <router-link v-if="!is_admin" :to="{ name: 'tickets', query: { create: 1 } }" class="btn btn-brand mt-6">
        <Icon name="support" /> {{ $t("Create Ticket") }}
      </router-link>
    </div>

    <ul v-if="is_admin" class="mx-auto mt-8 max-w-xl divide-y divide-line rounded-xl border border-line">
      <li v-for="step in steps" :key="step.page" class="flex gap-3 p-4">
        <Icon :name="step.done ? 'check_circle' : 'radio_button_unchecked'" :size="20" :class="step.done ? 'text-success' : 'text-muted-fg'" />
        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-3">
          <div class="min-w-0 flex-1 basis-44">
            <p class="text-sm font-medium">{{ step.title }}</p>
            <p class="mt-0.5 text-sm text-muted-fg">{{ step.text }}</p>
          </div>
          <Badge v-if="step.done" variant="success" badgeTitle="Done" />
          <router-link v-else :to="{ name: step.page }" class="btn btn-brand" :aria-label="`${$t('Set Up')}: ${step.title}`">{{ $t("Set Up") }}</router-link>
        </div>
      </li>
    </ul>
  </section>
</template>

<script>
import { mapState } from "pinia";
import { useAuthStore } from "@/store/auth.js";

export default {
  props: ["isSetProviders", "isSetBilling"],
  computed: {
    ...mapState(useAuthStore, ["is_admin"]),
    steps() {
      return [
        {
          page: "integrateCloudPlatForms",
          title: this.$t("Cloud Providers & Plans"),
          text: this.$t("Connect a cloud provider and put at least one plan on sale."),
          done: this.isSetProviders,
        },
        {
          page: "Settings",
          title: this.$t("Billing Settings"),
          text: this.$t("Add your company details and your currency."),
          done: this.isSetBilling,
        },
      ];
    },
  },
};
</script>
