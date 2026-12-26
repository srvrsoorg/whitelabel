<template>
  <GuestCard>
    <div class="py-6 text-center">
      <span class="icon-tile mx-auto h-12 w-12"><Icon name="settings" :size="24" /></span>
      <h1 class="mt-5 text-2xl font-semibold tracking-tight">{{ $t("This panel is not ready yet") }}</h1>
      <p class="mt-2 text-sm text-muted-fg">
        {{ $t("It is still being set up. Please try again later. If this is your panel, you can see what is missing in the account where you created it.") }}
      </p>
    </div>
  </GuestCard>
</template>
