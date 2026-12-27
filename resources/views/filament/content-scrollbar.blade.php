{{--
    A thin scrollbar that floats over the edge of the page content, so it takes no room:
    the content keeps the same width on long and short pages. The native one is hidden in theme.css.
    It shows only when the page is long enough to scroll, and it can be dragged.
--}}
<script data-navigate-once>
    (() => {
        const edgeGap = 2
        const minimumThumbHeight = 32
        let cleanUp = () => {}

        const setUp = () => {
            cleanUp()

            const scroller = document.querySelector('.fi-main-ctn')

            if (! scroller) {
                cleanUp = () => {}

                return
            }

            const thumb = document.createElement('div')
            thumb.className = 'whiba-content-scrollbar'
            document.body.appendChild(thumb)

            const trackBounds = () => {
                const box = scroller.getBoundingClientRect()
                const topbar = scroller.querySelector(':scope > .fi-topbar')
                const top = topbar ? topbar.getBoundingClientRect().bottom : box.top

                return { box, top: top + edgeGap, height: box.bottom - top - (edgeGap * 2) }
            }

            const update = () => {
                const { scrollHeight, clientHeight, scrollTop } = scroller
                const isScrollable = scrollHeight > clientHeight + 1

                thumb.classList.toggle('is-visible', isScrollable)

                if (! isScrollable) {
                    return
                }

                const track = trackBounds()
                const thumbHeight = Math.max(minimumThumbHeight, track.height * (clientHeight / scrollHeight))
                const progress = scrollTop / (scrollHeight - clientHeight)

                thumb.style.height = `${thumbHeight}px`
                thumb.style.top = `${track.top + ((track.height - thumbHeight) * progress)}px`

                if (getComputedStyle(scroller).direction === 'rtl') {
                    thumb.style.left = `${track.box.left + edgeGap}px`
                    thumb.style.right = ''
                } else {
                    thumb.style.right = `${window.innerWidth - track.box.right + edgeGap}px`
                    thumb.style.left = ''
                }
            }

            let dragStartY = 0
            let dragStartScrollTop = 0

            const onDragMove = (event) => {
                const track = trackBounds()
                const thumbHeight = thumb.getBoundingClientRect().height
                const scrollRange = scroller.scrollHeight - scroller.clientHeight
                const travel = track.height - thumbHeight

                if (travel > 0) {
                    scroller.scrollTop = dragStartScrollTop + ((event.clientY - dragStartY) * (scrollRange / travel))
                }
            }

            const onDragEnd = () => {
                thumb.classList.remove('is-dragging')
                document.removeEventListener('pointermove', onDragMove)
                document.removeEventListener('pointerup', onDragEnd)
            }

            thumb.addEventListener('pointerdown', (event) => {
                event.preventDefault()
                dragStartY = event.clientY
                dragStartScrollTop = scroller.scrollTop
                thumb.classList.add('is-dragging')
                document.addEventListener('pointermove', onDragMove)
                document.addEventListener('pointerup', onDragEnd)
            })

            const resizeObserver = new ResizeObserver(update)
            resizeObserver.observe(scroller)
            Array.from(scroller.children).forEach((child) => resizeObserver.observe(child))

            scroller.addEventListener('scroll', update, { passive: true })
            window.addEventListener('resize', update)
            update()

            cleanUp = () => {
                onDragEnd()
                resizeObserver.disconnect()
                window.removeEventListener('resize', update)
                thumb.remove()
            }
        }

        document.addEventListener('livewire:navigated', setUp)
    })()
</script>
