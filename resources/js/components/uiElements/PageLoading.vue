<template>
  <p role="status" class="sr-only">{{ $t("Loading") }}</p>
</template>

<script>
import { pageLoading } from "@/pageLoading";

// While this is on the page, its fields and .skel texts are shown as grey bars (see app.css).
export default {
  name: "PageLoading",
  created() {
    pageLoading.count++;
  },
  beforeUnmount() {
    pageLoading.count--;
  },
};
</script>
