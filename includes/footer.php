<?php if (current_user()): ?>
    </main>
    <footer class="foot">© <?= date('Y') ?> Mamun Or Rashid</footer>
  </div>
</div>
<?php else: ?>
</div>
<footer class="foot" style="text-align:center">© <?= date('Y') ?> Mamun Or Rashid</footer>
<?php endif; ?>
<script src="assets/app.js"></script>
</body>
</html>
