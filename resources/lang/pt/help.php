<?php

return [
    'package_price' => ':credits créditos · :price',
    'topics' => [
        'getting-started' => ['title' => 'Primeiros passos', 'summary' => 'Crie sua conta e sua primeira música.'],
        'creating-songs' => ['title' => 'Criação de músicas', 'summary' => 'Letras, estilos musicais, vozes e duração.'],
        'languages-and-pronunciation' => ['title' => 'Idiomas e pronúncia', 'summary' => 'Idiomas disponíveis e experimentais, e dicas para que a letra fique mais clara.'],
        'credits-and-payments' => ['title' => 'Créditos e pagamentos', 'summary' => 'Preços, compra de créditos e reembolsos.'],
        'files-covers-and-reels' => ['title' => 'Arquivos, capas e reels', 'summary' => 'Downloads, capas, reels e por quanto tempo os arquivos ficam disponíveis.'],
        'account-and-privacy' => ['title' => 'Conta e privacidade', 'summary' => 'Entrada, músicas privadas, compartilhamento e exclusão da conta.'],
        'fixing-problems' => ['title' => 'Solução de problemas', 'summary' => 'O que as mensagens de erro significam e o que você pode fazer.'],
    ],
    'articles' => [
        'what-is-shrang' => ['title' => 'O que é o Shrang?', 'body' => <<<'TEXT'
O Shrang transforma suas palavras em música. Cole um poema ou uma letra, ou conte uma ideia e deixe o Shrang escrever a letra. Depois, escolha um idioma, um estilo musical e uma voz. Em 1 a 2 minutos, você terá uma música pronta com capa. Também pode criar reels curtos para compartilhar.

O Shrang funciona no celular e no computador, em vários idiomas.
TEXT],
        'create-your-first-song' => ['title' => 'Crie sua primeira música', 'body' => <<<'TEXT'
1. Crie uma conta ou entre e escolha **Criar música**.
2. Escolha o idioma da sua música.
3. Cole sua letra ou escolha **Escreva a letra para mim** e conte sua ideia.
4. Escolha um estilo musical e uma voz ou deixe o Shrang escolher.
5. Escolha uma duração disponível: 30 segundos, 60 segundos ou 3 minutos.
6. Revise suas escolhas e selecione **Criar música**.

Você pode sair da página enquanto o Shrang trabalha. Abra a música pronta em **Meus clipes**.
TEXT],
        'free-credits' => ['title' => 'Créditos grátis ao criar uma conta', 'body' => <<<'TEXT'
Contas novas que atendam aos requisitos podem receber {{signup_bonus}} créditos grátis. Se o Shrang pedir para confirmar seu e-mail, faça isso primeiro. Cada pessoa pode receber os créditos grátis uma única vez. Um e-mail que já os recebeu ou uma rede que já atingiu o limite de créditos grátis pode não ter direito a recebê-los. Não crie contas extras para conseguir mais créditos. Créditos grátis não têm valor em dinheiro.
TEXT],
        'writing-lyrics' => ['title' => 'Como escrever uma letra fácil de cantar', 'body' => <<<'TEXT'
- Escreva uma letra curta. Músicas curtas costumam soar mais claras. Veja a recomendação de palavras abaixo do campo da letra.
- Escreva cada verso em uma linha e deixe uma linha vazia entre as estrofes. Essas pausas dão espaço para respirar durante o canto.
- Use a ortografia habitual. Enfeites de alongamento e símbolos decorativos são removidos automaticamente.
- Use palavras que você escreveu ou tem permissão para usar.
TEXT],
        'write-for-me' => ['title' => 'Deixe o Shrang escrever a letra', 'body' => <<<'TEXT'
Na etapa da letra, selecione **Escreva a letra para mim**. Conte sua ideia, como “primavera em Jalalabad” ou “uma música para o casamento do meu irmão”. Clique no botão que começa com **Escrever a letra em**, seguido do idioma da música. O Shrang escreve a letra nesse idioma. Você pode editar antes de criar a música. Escrever a letra é grátis.
TEXT],
        'style-and-voice' => ['title' => 'Como escolher um estilo e uma voz', 'body' => <<<'TEXT'
Cada idioma tem seus estilos. Por exemplo, ghazal ou attan para pachto, e pop ou música lenta para inglês. **Deixe o Shrang escolher** seleciona a opção que mais combina com sua letra. Você também pode descrever o som, por exemplo: “rubab suave, ritmo lento e emocionante”.

Vozes disponíveis: deixe o Shrang escolher, voz masculina, voz feminina, dueto ou coral.
TEXT],
        'song-lengths' => ['title' => 'Duração das músicas: 30 segundos, 60 segundos ou 3 minutos', 'body' => <<<'TEXT'
- 30 segundos: curta e clara, boa para redes sociais. Cabem cerca de {{words_30}} palavras.
- 60 segundos: uma música curta e completa. Cabem cerca de {{words_60}} palavras.
- 3 minutos: uma música completa com estrofes e refrão. Cabem cerca de {{words_180}} palavras.

Se a letra for longa para a duração escolhida, o Shrang mostra um aviso. Você ainda pode criar a música, mas algumas palavras podem ser cantadas depressa ou ficar de fora.
TEXT],
        'background-music' => ['title' => 'Música de fundo', 'body' => <<<'TEXT'
Música de fundo é música sem canto. Ela pode acompanhar narrações, podcasts, vídeos e conteúdo para redes sociais. Escolha **Criar música de fundo** na primeira etapa de Criar. Descreva o clima e crie a faixa. O custo é de {{bed_music}} créditos.
TEXT],
        'song-languages' => ['title' => 'Em quais idiomas posso criar músicas?', 'body' => <<<'TEXT'
O Shrang canta em vários idiomas, como pachto, dari, persa, urdu, árabe, hindi, inglês, espanhol, francês, alemão, português, japonês e coreano. Escolha o idioma na primeira etapa de Criar. Alguns aparecem como experimentais. Veja o próximo artigo.
TEXT],
        'experimental-languages' => ['title' => 'O que significa “Experimental”?', 'body' => <<<'TEXT'
{{experimental_music_ai}} Em outros idiomas, como pachto, dari, urdu e árabe, o Shrang usa suas próprias ferramentas de pronúncia. Os resultados costumam ser muito bons, mas podem variar mais. Por isso, as músicas de 60 segundos e 3 minutos nesses idiomas aparecem como experimentais. Para uma letra mais clara, escolha 30 segundos.
TEXT],
        'pronunciation-tips' => ['title' => 'Por que algumas palavras saem com a pronúncia errada?', 'body' => <<<'TEXT'
A voz que canta é criada por IA. Às vezes ela lê uma palavra de forma incorreta, principalmente em idiomas experimentais e em músicas longas. Algumas dicas:

- Escolha uma duração menor.
- Use a ortografia habitual.
- Escreva versos curtos e deixe uma linha vazia entre as estrofes.
- Tente de novo. Cada música sai de um jeito.

Melhoramos a pronúncia continuamente, palavra por palavra.
TEXT],
        'credit-costs' => ['title' => 'Quantos créditos custa cada opção?', 'body' => <<<'TEXT'
- Música de 30 segundos: {{song_30}} créditos
- Música de 60 segundos: {{song_60}} créditos
- Música de 3 minutos: {{song_180}} créditos
- Toda música inclui uma capa.
- Música de fundo: {{bed_music}} créditos
- Nova capa para uma música: {{new_cover}} créditos
- Reel: {{reel_price}}, até {{reels_per_day}} reels por dia
- **Escreva a letra para mim**: grátis

O Shrang mostra o preço antes de você confirmar.
TEXT],
        'buying-credits' => ['title' => 'Como comprar créditos', 'body' => <<<'TEXT'
Abra **Créditos** no menu e escolha um pacote:

{{packages}}

A Stripe processa o pagamento com segurança. Nunca vemos os dados do seu cartão. Os créditos entram logo após o pagamento e não expiram enquanto sua conta estiver ativa. Sem assinatura.
TEXT],
        'song-failed-credits' => ['title' => 'Minha música falhou. Perdi meus créditos?', 'body' => <<<'TEXT'
Não. Se uma música, capa ou reel falhar, os créditos voltam automaticamente para sua conta. Você não precisa falar com a gente.

1. Abra a música e leia a mensagem abaixo dela.
2. Clique em **Tente de novo**. A maioria dos problemas é temporária.
3. Se falhar de novo, use o link **Como resolver** na mensagem.
TEXT],
        'finished-song-refunds' => ['title' => 'Por que não há reembolso de créditos para uma música pronta?', 'body' => <<<'TEXT'
Cada música é criada por IA e cada resultado é diferente. Quando a música fica pronta, o trabalho foi concluído e os créditos são usados, mesmo que você não goste da pronúncia, da música ou da voz. Experimente uma duração menor, outro estilo ou outra voz, ou crie a música de novo.

Se você receber uma cobrança indevida, escreva para support@shrang.com em até 14 dias.
TEXT],
        'downloading-your-song' => ['title' => 'Como baixar sua música', 'body' => ''],
        'file-retention' => ['title' => 'Por quanto tempo meus arquivos ficam disponíveis?', 'body' => <<<'TEXT'
O Shrang é uma ferramenta de criação, não um serviço de armazenamento. Você pode baixar músicas, capas e reels por {{keep_days}} dias após a criação. Enviamos um e-mail {{reminder_days}} dias antes de excluir os arquivos. Em **Meus clipes**, você vê até quando cada item fica disponível. Depois, os arquivos são excluídos e não podem ser recuperados. O título e a letra da música ficam na sua conta.
TEXT],
        'cover-art' => ['title' => 'Capa da música', 'body' => <<<'TEXT'
A música inclui uma capa. Se não for possível criar a capa inclusa, a música continua disponível. Abra a música no **Estúdio** e escolha **Nova capa** para tentar criar a capa inclusa de novo, sem custo. Se já houver uma capa e você quiser outra, **Nova capa** custa {{new_cover}} créditos. Escolha **Usar a nova capa** ou **Manter a capa anterior**.
TEXT],
        'making-a-reel' => ['title' => 'Como criar um reel', 'body' => ''],
        'signing-in' => ['title' => 'Entrada e senhas', 'body' => <<<'TEXT'
Você pode entrar com e-mail e senha ou com Google. Esqueceu a senha? Na página de entrada, clique em **Esqueceu a senha?** e siga as instruções no e-mail. Se não encontrar nosso e-mail, procure na pasta de spam.
TEXT],
        'song-privacy' => ['title' => 'Quem pode ver minhas músicas?', 'body' => ''],
        'deleting-your-account' => ['title' => 'Como excluir sua conta', 'body' => <<<'TEXT'
Abra **Conta** e escolha **Excluir minha conta**. Siga as etapas de verificação que aparecerem e confirme. Sua conta e seus arquivos serão excluídos. Baixe antes o que quiser guardar. Não é possível desfazer a exclusão.

Podemos manter registros básicos, como os de pagamento, quando a lei exigir. Também guardamos registros codificados para evitar pedidos repetidos de créditos grátis. Consulte a [Política de privacidade](/privacy) para saber mais.
TEXT],
        'your-data-and-privacy' => ['title' => 'Seus dados e sua privacidade', 'body' => <<<'TEXT'
Não vendemos seus dados. Para pedir uma cópia, corrigir ou excluir os dados, escreva para support@shrang.com. Leia a [Política de privacidade](/privacy) completa para saber mais.
TEXT],
        'song-taking-a-long-time' => ['title' => 'A música está demorando', 'body' => <<<'TEXT'
Músicas costumam levar de 1 a 2 minutos, capas de 20 a 40 segundos e reels de 30 a 60 segundos. Se o serviço de música estiver ocupado, pode demorar mais. Você pode sair da página. O Shrang continua trabalhando e a música aparecerá em **Meus clipes**. Os créditos só são usados quando a música fica pronta.
TEXT],
        'lyrics-not-accepted' => ['title' => 'Sua letra não foi aceita', 'body' => <<<'TEXT'
Às vezes a IA musical rejeita letras parecidas com músicas existentes ou que tenham palavras não permitidas. Seus créditos são devolvidos. Tente mudar algumas linhas, remover nomes de artistas reais ou de músicas e criar de novo.

Músicas de 30 segundos funcionam melhor com letras curtas. Para uma letra mais longa, escolha 60 segundos.
TEXT],
        'error-message' => ['title' => 'Estou vendo uma mensagem de erro', 'body' => ''],
    ],
];
