<template>
  <section v-if="server?.user" class="panel">
    <div class="panel-head flex-wrap">
      <span class="icon-tile"><Icon name="account_circle" :size="18" /></span>
      <h2 class="flex-auto text-[15px] font-semibold tracking-tight">{{ $t("User") }}</h2>
      <router-link :to="{ name: 'userProfile', params: { user: server.user.id } }" class="btn btn-neutral">
        <Icon name="view" />
        {{ $t("View") }}
      </router-link>
    </div>
    <div class="flex items-center gap-4 p-5">
      <UserAvatar :name="server.user.name" class="h-11 w-11 text-base" />
      <div class="min-w-0 text-sm">
        <p class="truncate font-medium" v-tooltip="server.user.name">{{ server.user.name }}</p>
        <p class="flex items-center gap-1 text-muted-fg">
          <span class="truncate" v-tooltip="server.user.email">{{ server.user.email }}</span>
          <button
            type="button"
            :aria-label="$t('Copy email')"
            class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-sm hover:bg-muted hover:text-foreground"
            @click="copyToClipboard(server.user.email)"
          >
            <Icon name="copy" :size="14" />
          </button>
        </p>
      </div>
    </div>
  </section>
  <div v-else-if="!server" class="panel">
    <div class="panel-head min-h-[69px]"><Skeleton class="h-9 w-9" /><Skeleton class="h-5 w-28" /></div>
    <div class="flex items-center gap-4 p-5">
      <Skeleton class="h-11 w-11 flex-shrink-0 !rounded-full" />
      <div class="space-y-2"><Skeleton class="w-32" /><Skeleton class="w-44 max-w-full" /></div>
    </div>
  </div>
</template>

<script>
export default {
  name: "AdminServerDetails",
  props: {
    server: { type: Object, default: null },
  },
};
</script>
