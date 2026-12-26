<template>
  <div class="flex h-full w-full flex-col border-r border-line bg-sidebar text-sidebar-fg">
    <div class="flex h-16 flex-shrink-0 items-center border-b border-line px-4">
      <router-link :to="home" class="flex rounded-md outline-none focus-visible:ring-2 focus-visible:ring-brand">
        <BrandLogo />
      </router-link>
    </div>
    <nav class="custom-scrollbar min-h-0 flex-1 space-y-1 overflow-y-auto px-2 py-4" :aria-label="$t('Main menu')">
      <router-link v-if="back" :to="back.path" :class="[itemClass, idleClass, '!mb-3']">
        <Icon name="back" :size="18" class="text-muted-fg" />
        {{ $label(back.text) }}
      </router-link>
      <template v-for="link in menuList" :key="link.name">
        <router-link
          v-if="!link.children?.length"
          :to="link.url"
          :class="[itemClass, link.url === activeUrl ? activeClass : idleClass]"
          :aria-current="link.url === activeUrl ? 'page' : null"
        >
          <Icon :name="link.icon" :size="18" :class="link.url === activeUrl ? 'text-brand-text' : 'text-muted-fg'" />
          {{ $label(link.name) }}
        </router-link>
        <div v-else>
          <button
            type="button"
            :class="[itemClass, idleClass]"
            :aria-expanded="isOpen(link)"
            @click="toggled[link.name] = !isOpen(link)"
          >
            <Icon :name="link.icon" :size="18" class="text-muted-fg" />
            <span class="flex-1 text-left">{{ $label(link.name) }}</span>
            <Icon name="chevron-right" :class="['transition-transform', { 'rotate-90': isOpen(link) }]" />
          </button>
          <div v-if="isOpen(link)" class="ml-[1.15rem] mt-0.5 space-y-0.5 border-l border-line pl-2">
            <router-link
              v-for="child in link.children"
              :key="child.url"
              :to="child.url"
              :class="[itemClass, child.url === activeUrl ? activeClass : idleClass]"
              :aria-current="child.url === activeUrl ? 'page' : null"
            >
              {{ $label(child.name) }}
            </router-link>
          </div>
        </div>
      </template>
    </nav>
  </div>
</template>

<script>
export default {
  name: "SideMenuItems",
  props: {
    menuList: { type: Array, required: true },
    home: { type: String, required: true },
    back: { type: Object, default: null },
  },
  data() {
    return {
      toggled: {},
      itemClass:
        "relative flex h-9 w-full items-center gap-3 rounded-sm px-2.5 text-sm font-medium outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand",
      idleClass: "text-sidebar-fg/80 hover:bg-sidebar-accent/60 hover:text-sidebar-fg",
      activeClass:
        "bg-sidebar-accent text-foreground before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-brand",
    };
  },
  computed: {
    // The longest menu address the current page is under.
    activeUrl() {
      const path = this.$route.path.replace(/\/$/, "") || "/";
      if (path.startsWith("/server")) return "/";
      return this.menuList
        .flatMap((link) => link.children?.map((child) => child.url) ?? [link.url])
        .filter((url) => path === url || (url !== "/" && url !== "/admin" && path.startsWith(`${url}/`)))
        .sort((a, b) => b.length - a.length)[0];
    },
  },
  methods: {
    isOpen(link) {
      return this.toggled[link.name] ?? (link.open || link.children.some((child) => child.url === this.activeUrl));
    },
  },
};
</script>
