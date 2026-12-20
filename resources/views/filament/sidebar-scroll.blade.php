{{-- Keeps the sidebar where it was scrolled to when moving between pages, so the menu does not jump back to the top. --}}
<script>
    (() => {
        const nav = document.currentScript.closest('.fi-sidebar-nav')
        const storageKey = 'whiba.sidebarScroll'

        if (! nav) {
            return
        }

        const savedScroll = sessionStorage.getItem(storageKey)

        if (savedScroll !== null) {
            nav.scrollTop = Number(savedScroll)
        }

        const saveScroll = () => sessionStorage.setItem(storageKey, String(nav.scrollTop))

        nav.addEventListener('scroll', saveScroll, { passive: true })
        window.addEventListener('pagehide', saveScroll)
    })()
</script>
