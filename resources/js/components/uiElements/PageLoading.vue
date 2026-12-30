<template>
  <p role="status" class="sr-only">{{ $t("Loading") }}</p>
</template>

<script>
import { pageLoading } from "@/pageLoading";

// Turns the fields and .skel texts of the page into grey bars (app.css).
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
