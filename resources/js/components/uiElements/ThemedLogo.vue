<template>
  <img v-bind="$attrs" :src="src" :alt="alt" class="dark:hidden" />
  <img v-if="theme.dark" v-bind="$attrs" :src="dark || lighter || src" :alt="alt" class="hidden dark:block" />
</template>

<script>
import { theme } from "@/theme";
import { lightenLogo } from "@/lightenLogo";

export default {
  name: "ThemedLogo",
  inheritAttrs: false,
  props: {
    src: { type: String, required: true },
    dark: { type: String, default: null },
    alt: { type: String, default: "" },
  },
  data() {
    return { theme, lighter: null };
  },
  watch: {
    "theme.dark": { handler: "lighten", immediate: true },
    src: "lighten",
  },
  methods: {
    async lighten() {
      if (!theme.dark || this.dark) return;
      const { src } = this;
      const lighter = await lightenLogo(src);
      if (src === this.src) this.lighter = lighter;
    },
  },
};
</script>
