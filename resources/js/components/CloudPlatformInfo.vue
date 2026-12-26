<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="panel p-5 mt-5">
    <div class="grid grid-cols-4 gap-4">
      <div class="sm:col-span-3 col-span-4">
        <div class="flex items-center gap-3">
          <img src="/logo/alert.png" class="w-7" />
          <p class="font-semibold tracking-tight text-2xl">{{ $t("Setup Not Finished") }}</p>
        </div>
        <div class="flex gap-4 my-4 xl:items-center mt-7">
          <div>
            <span
              class="inline-flex p-1.5 rounded-md bg-brand/10 text-brand-text"
            ><Icon name="integration_instructions" :size="20" /></span>
          </div>
          <div>
            <p class="text-muted-fg">
              {{ $t("You can't create a server yet, because the setup of this panel is not finished.") }}
            </p>
          </div>
        </div>

        <div class="flex gap-4 xl:items-center my-4">
          <div>
            <span
              class="inline-flex p-1.5 rounded-md bg-brand/10 text-brand-text"
            ><Icon name="integration_instructions" :size="20" /></span>
          </div>
          <div>
            <p class="text-muted-fg">
              <template v-if="is_admin">
                {{ $t("Please complete the settings below.") }}
              </template>
              <template v-else>
                <i18n-t keypath="Please {link}." tag="span" scope="global"><template #link><router-link :to="{ name: 'tickets' }" class="underline">{{ $t("open a support ticket") }}</router-link></template></i18n-t>
              </template>
            </p>
          </div>
        </div>

        <div class="flex gap-4 xl:items-center my-4">
          <div>
            <span
              class="inline-flex p-1.5 rounded-md bg-brand/10 text-brand-text"
            ><Icon name="integration_instructions" :size="20" /></span>
          </div>
          <div>
            <p class="text-muted-fg">
              {{ $t("As soon as the setup is finished, you can create a server.") }}
            </p>
          </div>
        </div>
      </div>
      <div class="hidden sm:block">
        <img src="/logo/server.png" class="2xl:w-64 w-full" />
      </div>
    </div>
    <template v-if="is_admin">
      <div class="text-[16px] font-medium xl:py-0 mt-5 mb-3">
        <p>
          {{ $t("Complete the setup here:") }}
        </p>
      </div>
      <div class="mt-2 sm:mt-0 inline-block" v-if="!isSetProviders">
        <router-link
          :to="{ name: 'integrateCloudPlatForms' }"
          class="font-medium text-sm xs:flex items-center gap-1 text-brand-text"
        >
          <span>{{ $t("Manage Cloud Providers") }}</span>
          <span
            class="text-brand-text inline-flex cursor-pointer -rotate-45 pr-1.5 xs:pr-0"
          ><Icon name="link" :size="20" /></span>
        </router-link>
      </div>
      <br>
      <div class="mt-2 sm:mt-0 inline-block" v-if="!isSetBilling">
        <router-link
          :to="{ name: 'Settings' }"
          class="font-medium text-sm xs:flex items-center gap-1 text-brand-text"
        >
          <span>{{ $t("Setup Billing Details") }}</span>
          <span
            class="text-brand-text inline-flex cursor-pointer -rotate-45 pr-1.5 xs:pr-0"
          ><Icon name="link" :size="20" /></span>
        </router-link>
      </div>
    </template>
  </div>
</template>

<script>
import { mapState } from "pinia";
import { useAuthStore } from "@/store/auth.js";

export default {
  data() {
    return {
      breadcrumb: {
        icon: "integration_instructions",
        pages: [
        { name: "Setup Not Finished" }
        ],
      },
    };
  },
  props: ["isSetProviders", "isSetBilling"],
  computed: {
    ...mapState(useAuthStore, ["is_admin"]),
  },
};
</script>
