<script setup lang="ts">
import { useData } from 'vitepress'
import { onMounted, ref, watch } from 'vue'

const props = defineProps<{ graph: string; id: string }>()

const { isDark } = useData()
const svg = ref('')

// mermaid needs the DOM, so it renders in the browser only
async function render(): Promise<void> {
  const { render } = await import('mermaid')
  const result = await render(props.id, decodeURIComponent(props.graph), {
    config: { theme: isDark.value ? 'dark' : 'default' },
  })
  svg.value = result.svg
}

onMounted(render)
watch(isDark, render)
</script>

<template>
  <div class="mermaid" v-html="svg" />
</template>
