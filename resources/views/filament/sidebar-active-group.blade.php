{{--
    Menú lateral: los grupos nacen cerrados y solo queda abierto el que contiene la página activa.
    Filament guarda los grupos plegados en localStorage y no abre por sí solo el grupo activo, así que
    se recalcula en cada carga: se plegan todos los grupos con etiqueta salvo el activo. Corre antes de que
    Alpine arranque (lee la misma clave) y oculta los plegados de inmediato para que no haya parpadeo.
--}}
<script>
    (() => {
        const key = 'filament:sidebar:collapsed_groups'
        const groups = [...document.querySelectorAll('.fi-sidebar-nav .fi-sidebar-group')].filter(
            (group) => group.dataset.groupLabel,
        )
        const collapsed = groups.filter((group) => ! group.classList.contains('fi-active'))

        try {
            localStorage.setItem(key, JSON.stringify(collapsed.map((group) => group.dataset.groupLabel)))
        } catch (error) {
            // Sin almacenamiento disponible solo se pierde la memoria entre páginas, no el plegado de esta.
        }

        groups.forEach((group) => {
            const isCollapsed = collapsed.includes(group)

            group.classList.toggle('fi-collapsed', isCollapsed)
            group.querySelector('.fi-sidebar-group-items').style.display = isCollapsed ? 'none' : ''
        })
    })()
</script>
