<template>
  <span
    role="img"
    :aria-label="name"
    class="relative inline-flex flex-shrink-0 items-center justify-center overflow-hidden rounded-full bg-[color:var(--brand-600)] text-white font-semibold uppercase select-none"
  >
    <span aria-hidden="true">{{ initial }}</span>
    <img
      v-if="imageUrl && !failed"
      v-show="loaded"
      :src="imageUrl"
      alt=""
      class="absolute inset-0 h-full w-full object-cover"
      @load="loaded = true"
      @error="failed = true"
    />
  </span>
</template>

<script>
export default {
  name: "UserAvatar",
  props: {
    src: {
      type: String,
      default: "",
    },
    name: {
      type: String,
      default: "",
    },
  },
  data() {
    return {
      loaded: false,
      failed: false,
    };
  },
  computed: {
    initial() {
      return Array.from(this.name?.trim() || "?")[0];
    },
    // Without d=404 Gravatar answers with its own logo when there is no picture.
    imageUrl() {
      if (!this.src) return "";
      try {
        const url = new URL(this.src, window.location.origin);
        if (/(^|\.)gravatar\.com$/.test(url.hostname)) {
          url.searchParams.set("d", "404");
        }
        return url.href;
      } catch {
        return "";
      }
    },
  },
  watch: {
    imageUrl() {
      this.loaded = false;
      this.failed = false;
    },
  },
};
</script>
