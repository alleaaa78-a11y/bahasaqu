<?php
// Penutup halaman dashboard: footer, Bootstrap JS, dan script.js.

function page_end(): void {
?>

    </main>

    <!-- FOOTER -->
    <footer class="app-footer">
        &copy; <?= date('Y') ?> BAHASAQU &middot;
        Sistem Informasi Kegiatan Bahasa Asrama
    </footer>

</div>

<!-- BOOTSTRAP JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- JAVASCRIPT UTAMA -->
<script src="<?= ROOT ?>assets/js/script.js"></script>

</body>
</html>

<?php
}