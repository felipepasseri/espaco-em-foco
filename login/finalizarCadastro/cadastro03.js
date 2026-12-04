const profilePicInput = document.getElementById('profilePic');
const imagePreview = document.getElementById('imagePreview');
const previewContainer = document.getElementById('previewContainer');
const placeholderText = document.getElementById('placeholderText');
profilePicInput.addEventListener('change', function() {
    const file = this.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            imagePreview.src = e.target.result;
            imagePreview.style.display = 'block';
            placeholderText.style.display = 'none';
            previewContainer.style.borderStyle = 'solid';
        }
        reader.readAsDataURL(file);
    } else {
        imagePreview.src = '';
        imagePreview.style.display = 'none';
        placeholderText.style.display = 'block';
        previewContainer.style.borderStyle = 'dashed';
    }
});
// Termos e condições (só aparecem no cadastro com Google/Microsoft ainda sem conta)
const linkTermos = document.getElementById('terms-screen-link');
const telaTermos = document.getElementById('terms-screen');
const fecharTermos = document.querySelector('.terms-screen-button');
if (linkTermos && telaTermos && fecharTermos) {
    linkTermos.addEventListener('click', (e) => {
        e.preventDefault();
        telaTermos.style.display = 'block';
    });
    fecharTermos.addEventListener('click', () => {
        telaTermos.style.display = 'none';
    });
}
