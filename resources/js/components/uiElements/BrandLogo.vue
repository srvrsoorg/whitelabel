<template>
  <span :class="needsLightPlate ? 'inline-flex rounded-lg bg-white px-2 py-1' : 'inline-flex'">
    <img class="h-8 w-auto max-w-[200px] object-contain" :src="src" :alt="app_name" />
  </span>
</template>

<script>
import { theme } from "@/theme";

export default {
  name: "BrandLogo",
  computed: {
    darkLogo() {
      return this.siteSettings.logo_dark || null;
    },
    src() {
      return (theme.dark && this.darkLogo) || this.logo || "/logo/whitelabel-logo.png";
    },
    // Without a dark logo, the normal one could be unreadable on a dark background.
    needsLightPlate() {
      return theme.dark && !this.darkLogo;
    },
  },
};
</script>
