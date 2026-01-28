<?php
// footer.php
?>
                </div> <!-- Close the main content column -->
            </div> <!-- Close the row -->
        </div> <!-- Close the container-fluid -->

        <footer class="bg-dark text-white mt-5">
            <div class="container py-4">
                <div class="row">
                    <div class="col-md-4 mb-4 mb-md-0">
                        <h5 class="text-primary">
                            <i class="fas fa-graduation-cap me-2"></i>Equizes Malaysia
                        </h5>
                        <p class="" style="color:white;">
                            Sistem pengurusan kuiz komprehensif untuk institusi pendidikan di Malaysia.<br>
                            Memudahkan proses penciptaan, pengambilan, dan penilaian kuiz secara digital.
                        </p>
                        <div class="social-links">
                            <a href="#" class="text-white me-3"><i class="fab fa-facebook-f"></i></a>
                            <a href="#" class="text-white me-3"><i class="fab fa-twitter"></i></a>
                            <a href="#" class="text-white me-3"><i class="fab fa-linkedin-in"></i></a>
                            <a href="#" class="text-white"><i class="fab fa-github"></i></a>
                        </div>
                    </div>
                    
                    <div class="col-md-2 mb-4 mb-md-0">
                        <h6 class="text-primary">Pautan Pantas</h6>
                        <ul class="list-unstyled">
                            <li><a href="../index.php" class=" text-decoration-none">Laman Utama</a></li>
                            <li><a href="../about.php" class=" text-decoration-none">Tentang</a></li>
                            <li><a href="../contact.php" class=" text-decoration-none">Hubungi Kami</a></li>
                            <li><a href="../help.php" class=" text-decoration-none">Bantuan</a></li>
                        </ul>
                    </div>
                    
                    <div class="col-md-3 mb-4 mb-md-0">
                        <h6 class="text-primary">Sumber Pengguna</h6>
                        <ul class="list-unstyled">
                            <?php if (isset($_SESSION['role'])): ?>
                                <li><a href="<?php echo $_SESSION['role']; ?>/index.php" class=" text-decoration-none">Papan Pemuka</a></li>
                                <?php if ($_SESSION['role'] === 'student'): ?>
                                    <li><a href="student/take_quiz.php" class=" text-decoration-none">Ambil Kuiz</a></li>
                                    <li><a href="student/view_results.php" class=" text-decoration-none">Keputusan Saya</a></li>
                                <?php elseif ($_SESSION['role'] === 'lecturer'): ?>
                                    <li><a href="lecturer/create_quiz.php" class=" text-decoration-none">Cipta Kuiz</a></li>
                                    <li><a href="lecturer/view_results.php" class=" text-decoration-none">Lihat Keputusan</a></li>
                                <?php elseif ($_SESSION['role'] === 'admin'): ?>
                                    <li><a href="admin/manage_users.php" class=" text-decoration-none">Urus Pengguna</a></li>
                                    <li><a href="admin/view_reports.php" class=" text-decoration-none">Laporan</a></li>
                                <?php endif; ?>
                            <?php else: ?>
                                <li><a href="../login.php" class=" text-decoration-none">Log Masuk</a></li>
                                <li><a href="../register.php" class=" text-decoration-none">Daftar</a></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                    
                    <div class="col-md-3">
                        <h6 class="text-primary">Maklumat Perhubungan</h6>
                        <ul class="list-unstyled ">
                            <li><i class="fas fa-envelope me-2"></i> sokongan@equizes.my</li>
                            <li><i class="fas fa-phone me-2"></i> +60 3-1234 5678</li>
                            <li><i class="fas fa-map-marker-alt me-2"></i> Jalan Pendidikan 1, 43000 Kajang, Selangor</li>
                            <li><i class="fas fa-clock me-2"></i> Isnin-Jumaat: 8:30 pagi - 5:30 petang</li>
                        </ul>
                    </div>
                </div>
                
                <hr class="my-4 bg-secondary">
                
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <p class=" mb-0">
                            &copy; <?php echo date('Y'); ?> Equizes Malaysia. Hak cipta terpelihara.
                            <span class="text-white">v1.0.0</span>
                        </p>
                    </div>
                    <div class="col-md-6 text-md-end">
                        <a href="../privacy.php" class=" text-decoration-none me-3">Dasar Privasi</a>
                        <a href="../terms.php" class=" text-decoration-none">Terma Perkhidmatan</a>
                    </div>
                </div>
            </div>
        </footer>

        <!-- Back to Top Button -->
        <button onclick="topFunction()" id="backToTop" class="btn btn-primary rounded-circle shadow" 
                style="position: fixed; bottom: 20px; right: 20px; display: none;">
            <i class="fas fa-arrow-up"></i>
        </button>

        <!-- Bootstrap JS and dependencies -->
        <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.min.js"></script>
        
        <!-- Custom Scripts -->
        <script>
            // Back to top button
            const backToTopButton = document.getElementById("backToTop");
            
            window.onscroll = function() {
                if (document.body.scrollTop > 100 || document.documentElement.scrollTop > 100) {
                    backToTopButton.style.display = "block";
                } else {
                    backToTopButton.style.display = "none";
                }
            };
            
            function topFunction() {
                document.body.scrollTop = 0; // For Safari
                document.documentElement.scrollTop = 0; // For Chrome, Firefox, IE and Opera
            }
            
            // Auto-hide alerts after 5 seconds
            document.addEventListener('DOMContentLoaded', function() {
                const alerts = document.querySelectorAll('.alert');
                alerts.forEach(alert => {
                    setTimeout(() => {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }, 5000);
                });
            });
            
            // Tooltip initialization
            const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            const tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
            
            // Popover initialization
            const popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
            const popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
                return new bootstrap.Popover(popoverTriggerEl);
            });
            
            // Active nav link highlighting
            document.addEventListener('DOMContentLoaded', function() {
                const currentPage = window.location.pathname.split('/').pop();
                const navLinks = document.querySelectorAll('.nav-link');
                
                navLinks.forEach(link => {
                    const linkPage = link.getAttribute('href').split('/').pop();
                    if (linkPage === currentPage || 
                        (currentPage === '' && linkPage === 'index.php') ||
                        (linkPage.includes(currentPage) && currentPage !== '')) {
                        link.classList.add('active');
                    } else {
                        link.classList.remove('active');
                    }
                });
            });
        </script>
    </body>
</html>