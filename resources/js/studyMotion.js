let activeTransition;

export function studyViewTransition(direction) {
    if (!document.startViewTransition || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return false;
    }

    return (transition) => {
        const root = document.documentElement;
        activeTransition = transition;
        root.dataset.studyTransition = direction;

        const cleanUp = () => {
            if (activeTransition === transition) {
                delete root.dataset.studyTransition;
                activeTransition = undefined;
            }
        };
        transition.finished.then(cleanUp, cleanUp);
    };
}
