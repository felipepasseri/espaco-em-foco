const vazia = document.querySelector('.empty-password')
const vazia2 = document.querySelector('.empty-password2')
const diferentes = document.querySelector('.empty-password3')
const senha = document.querySelector('#passwordSign')
const senha2 = document.querySelector('#password2Sign')

document.querySelector('form').addEventListener('submit', (event) => {
    const faltaSenha = senha.value.trim() === ''
    const faltaSenha2 = senha2.value.trim() === ''
    const naoCoincidem = !faltaSenha && !faltaSenha2 && senha.value !== senha2.value

    vazia.style.display = faltaSenha ? 'block' : 'none'
    vazia2.style.display = faltaSenha2 ? 'block' : 'none'
    diferentes.style.display = naoCoincidem ? 'block' : 'none'

    if (faltaSenha || faltaSenha2 || naoCoincidem) {
        event.preventDefault()
    }
})
