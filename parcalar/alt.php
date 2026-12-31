<?php
/**
 * Ortak sayfa alt kısmı: ana alanın kapanışı, alt bilgi ve tema betiği.
 */
?>
            <footer class="alt-bilgi">
                <span>BütçeTakip · Kişisel Harcama ve Bütçe Takip Sistemi · 2026</span>
                <span>Güvenli çıktı: <code>htmlspecialchars()</code> · Veritabanı: MySQL PDO</span>
            </footer>
        </main>
    </div>
</div>

<script>
// Gece/gündüz teması: seçim tarayıcıda (localStorage) saklanır
function temaDegistir() {
    var gece = document.documentElement.classList.toggle('gece');
    localStorage.setItem('tema', gece ? 'gece' : 'gunduz');
}
</script>
</body>
</html>
