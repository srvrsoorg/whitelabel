<template>
  <div class="guest-grid flex min-h-screen flex-col items-center justify-center px-4 py-20">
    <div class="absolute right-4 top-4 flex gap-2"><LanguageMenu /><ThemeToggle /></div>
    <main class="guest-card panel w-full max-w-md">
      <div class="p-6 sm:p-8">
        <div class="flex justify-center"><BrandLogo @load="centreLogo" /></div>
        <div class="mt-7 text-center">
          <span v-if="icon" class="icon-tile mx-auto mb-4 h-12 w-12">
            <Icon :name="icon" :size="24" :class="{ 'animate-spin': icon === 'spinner' }" />
          </span>
          <h1 class="text-balance text-xl font-semibold tracking-tight">{{ title }}</h1>
          <p v-if="text" class="mt-1.5 text-balance break-words text-sm text-muted-fg">{{ text }}</p>
        </div>
        <slot />
      </div>
      <div v-if="$slots.foot" class="rounded-b-2xl border-t border-line bg-muted/30 px-6 py-4 text-center text-sm text-muted-fg">
        <slot name="foot" />
      </div>
    </main>
  </div>
</template>

<script>
import LanguageMenu from "@/components/layout/LanguageMenu.vue";
import ThemeToggle from "@/components/layout/ThemeToggle.vue";
import { centreLogo } from "@/centreLogo";

export default {
  name: "GuestCard",
  components: { LanguageMenu, ThemeToggle },
  props: {
    title: { type: String, required: true },
    text: { type: String, default: null },
    icon: { type: String, default: null },
  },
  methods: { centreLogo },
};
</script>
