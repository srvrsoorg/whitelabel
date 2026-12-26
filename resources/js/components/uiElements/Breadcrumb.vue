<template>
  <Teleport v-if="breadcrumb && ready" to="#page-crumb" :disabled="!inTopBar">
    <nav :aria-label="$t('Page path')" :class="inTopBar ? '' : 'mb-4'">
      <ol class="flex min-w-0 items-center gap-2 text-sm font-medium text-muted-fg">
        <li
          v-for="(page, index) in breadcrumb.pages"
          :key="page.name"
          :class="['min-w-0 items-center gap-2', index < breadcrumb.pages.length - 1 ? 'hidden sm:flex' : 'flex']"
        >
          <span v-if="index" class="hidden text-muted-fg/50 sm:inline" aria-hidden="true">/</span>
          <router-link v-if="page.path" :to="page.path" class="max-w-72 truncate hover:text-foreground">
            {{ $label(page.name) }}
          </router-link>
          <span
            v-else
            :class="['max-w-72 truncate', { 'text-foreground': index === breadcrumb.pages.length - 1 }]"
          >
            {{ $label(page.name) }}
          </span>
        </li>
      </ol>
    </nav>
  </Teleport>
</template>

<script>
export default {
  props: ["breadcrumb"],
  data() {
    return { ready: false, inTopBar: false };
  },
  mounted() {
    // The admin layout has no place for it in its top bar yet.
    this.inTopBar = Boolean(document.getElementById("page-crumb"));
    this.ready = true;
  },
};
</script>
