    <script>
        document.querySelectorAll('.pb-send').forEach((form) => {
            const button = form.querySelector('button[type="submit"]');
            if (button.disabled) return;

            form.addEventListener('submit', () => { button.disabled = true; });
            window.addEventListener('pageshow', () => { button.disabled = false; });
        });
    </script>
