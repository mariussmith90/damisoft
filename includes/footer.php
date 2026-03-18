</div>
    <!-- /.content-wrapper -->
    
    <footer class="main-footer">
        <div class="footer-content">
            <div><b>Versiune</b> 1.0.0</div>
            <div><strong>Copyright &copy; <?php echo date('Y'); ?> <a href="https://damismedia.ro"><?php echo COMPANY_NAME; ?></a>.</strong> Toate drepturile rezervate.</div>
        </div>
    </footer>
    
    <!-- Control Sidebar -->
    <aside class="control-sidebar control-sidebar-dark">
        <!-- Control sidebar content goes here -->
    </aside>
    <!-- /.control-sidebar -->
</div>
<!-- ./wrapper -->

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Bootstrap 4 -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- AdminLTE App -->
<script src="js/script.js"></script>

<script>
    // Auto-hide alerts after 5 seconds
    $(document).ready(function() {
        setTimeout(function() {
            $('.alert').fadeOut('slow');
        }, 5000);
        
        // Toggle sidebar on mobile
        $('.menu-toggle').on('click', function() {
            $('.sidebar').toggleClass('active');
        });
    });
</script>

</body>
</html>
