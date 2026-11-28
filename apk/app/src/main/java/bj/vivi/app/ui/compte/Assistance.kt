package bj.vivi.app.ui.compte

import android.content.Context
import android.net.Uri
import android.provider.OpenableColumns
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Description
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.foundation.layout.heightIn as hauteurMin
import bj.vivi.app.data.FichierMessage
import bj.vivi.app.ui.ouvrirLien
import coil.compose.AsyncImage
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.toRequestBody
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.material.icons.outlined.Person
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.text.withLink
import androidx.compose.ui.semantics.contentDescription
import bj.vivi.app.ui.composants.BoutonContour
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Send
import androidx.compose.material.icons.outlined.SupportAgent
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import bj.vivi.app.data.ConversationAssistance
import bj.vivi.app.data.MessageAssistance
import bj.vivi.app.data.appel
import bj.vivi.app.data.corps
import bj.vivi.app.ui.Messages
import bj.vivi.app.ui.composants.BarreTitre
import bj.vivi.app.ui.composants.EtatErreur
import bj.vivi.app.ui.composants.Separateur
import bj.vivi.app.ui.theme.Vivi
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch

/**
 * Assistance VIVI (même conversation que la page « Assistance » du site) : l'assistant automatique répond
 * tout de suite aux questions courantes, puis un conseiller prend le relais ; ses réponses arrivent toutes les 8 s.
 */
class AssistanceViewModel : ViewModel() {
    val messages = mutableStateListOf<MessageAssistance>()
    var avecEquipe by mutableStateOf(false)
        private set
    var chargement by mutableStateOf(true)
        private set
    var erreur by mutableStateOf<String?>(null)
        private set
    var envoi by mutableStateOf(false)
        private set

    init {
        charger()
        viewModelScope.launch {
            while (isActive) {
                delay(8_000)
                if (!chargement && erreur == null) actualiser()
            }
        }
    }

    fun charger() {
        chargement = true
        erreur = null
        viewModelScope.launch {
            appel { assistance() }
                .onSuccess { messages.clear(); recevoir(it.data) }
                .onFailure { erreur = it.message ?: "Impossible d’ouvrir l’assistance." }
            chargement = false
        }
    }

    private suspend fun actualiser() {
        appel { assistance(messages.lastOrNull()?.id) }.onSuccess { recevoir(it.data) }
    }

    fun envoyer(texte: String, surEchec: (String) -> Unit = {}) {
        val t = texte.trim()
        if (t.isEmpty() || envoi) return
        viewModelScope.launch {
            envoi = true
            appel { envoyerAssistance(corps("texte" to t)) }
                .onSuccess { recevoir(it.data) }
                .onFailure { Messages.erreur(it.message ?: "Le message n’est pas parti."); surEchec(t) }
            envoi = false
        }
    }

    /** Fichier choisi, en attente d'envoi (avec le texte éventuel). */
    var fichier by mutableStateOf<FichierChoisi?>(null)

    /** Lit le fichier choisi (nom, type, taille) ; refuse au-delà de 10 Mo, comme le serveur. */
    fun choisir(context: Context, uri: Uri?) {
        if (uri == null) return
        val r = context.contentResolver
        var nom = "fichier"
        var taille = -1L
        r.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE), null, null, null)?.use { c ->
            if (c.moveToFirst()) {
                c.getString(0)?.let { nom = it }
                if (!c.isNull(1)) taille = c.getLong(1)
            }
        }
        if (taille > TAILLE_MAX) { Messages.erreur("Ce fichier dépasse 10 Mo. Choisissez un fichier plus léger."); return }
        fichier = FichierChoisi(uri, nom, r.getType(uri) ?: "application/octet-stream")
    }

    fun envoyerAvecFichier(context: Context, texte: String, surEchec: (String) -> Unit = {}) {
        val f = fichier ?: return envoyer(texte, surEchec)
        if (envoi) return
        val t = texte.trim()
        viewModelScope.launch {
            envoi = true
            val octets = runCatching { context.contentResolver.openInputStream(f.uri)?.use { it.readBytes() } }.getOrNull()
            when {
                octets == null -> { Messages.erreur("Impossible de lire ce fichier."); surEchec(t) }
                octets.size > TAILLE_MAX -> { Messages.erreur("Ce fichier dépasse 10 Mo."); surEchec(t) }
                else -> appel {
                    envoyerAssistanceFichier(
                        MultipartBody.Part.createFormData("texte", t),
                        MultipartBody.Part.createFormData("fichier", f.nom, octets.toRequestBody(f.type.toMediaTypeOrNull())),
                    )
                }
                    .onSuccess { fichier = null; recevoir(it.data) }
                    .onFailure { Messages.erreur(it.message ?: "Le fichier n’est pas parti."); surEchec(t) }
            }
            envoi = false
        }
    }

    fun conseiller() {
        if (envoi) return
        viewModelScope.launch {
            envoi = true
            appel { conseillerAssistance() }.onSuccess { recevoir(it.data) }.onFailure { Messages.erreur(it.message ?: "") }
            envoi = false
        }
    }

    private fun recevoir(c: ConversationAssistance) {
        avecEquipe = c.avecEquipe
        val connus = messages.map { it.id }.toSet()
        messages.addAll(c.messages.filter { it.id !in connus })
    }

    /** Suggestions du dernier message de l'assistant ; « Parler à un conseiller » a déjà son bouton en haut. */
    val suggestions: List<String>
        get() = messages.lastOrNull()?.takeIf { it.auteur != "utilisateur" }?.suggestions.orEmpty()
            .filter { avecEquipe || it != CONSEILLER }

    companion object {
        const val CONSEILLER = "Parler à un conseiller"
        const val TAILLE_MAX = 10L * 1024 * 1024

        /** Types acceptés par le serveur (App\Support\PieceJointe). */
        val TYPES = arrayOf(
            "image/*", "application/pdf", "text/plain",
            "application/msword", "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
            "application/vnd.ms-excel", "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        )
    }
}

data class FichierChoisi(val uri: Uri, val nom: String, val type: String)

@OptIn(androidx.compose.material3.ExperimentalMaterial3Api::class)
@Composable
fun EcranAssistance(onRetour: () -> Unit, vm: AssistanceViewModel = viewModel()) {
    var texte by rememberSaveable { mutableStateOf("") }
    val liste = rememberLazyListState()
    val context = LocalContext.current
    val choix = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { vm.choisir(context, it) }

    LaunchedEffect(vm.messages.size, vm.envoi) {
        val total = vm.messages.size + if (vm.envoi) 1 else 0
        if (total > 0) liste.animateScrollToItem(total - 1)
    }

    Scaffold(containerColor = Vivi.Sand, topBar = { BarreTitre("Assistance", onRetour) }) { marges ->
        Column(Modifier.padding(marges).fillMaxSize().imePadding()) {
            // En-tête de la conversation : logo, état, accès direct à un conseiller
            Row(Modifier.fillMaxWidth().background(Vivi.White).padding(horizontal = 16.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(42.dp)) {
                    Box(Modifier.fillMaxSize().clip(CircleShape).background(Vivi.Teal700), contentAlignment = Alignment.Center) {
                        Icon(Icons.Outlined.SupportAgent, contentDescription = null, tint = Vivi.White, modifier = Modifier.size(22.dp))
                    }
                    Box(Modifier.align(Alignment.BottomEnd).size(12.dp).clip(CircleShape).background(Vivi.White).padding(2.dp)
                        .clip(CircleShape).background(if (vm.avecEquipe) Vivi.Orange400 else Vivi.Success))
                }
                Column(Modifier.weight(1f).padding(start = 12.dp)) {
                    Text("Assistance VIVI", style = MaterialTheme.typography.titleSmall, maxLines = 1)
                    Text(if (vm.avecEquipe) "Un conseiller vous répond ici" else "Réponse immédiate",
                        style = MaterialTheme.typography.bodySmall, color = Vivi.Muted, maxLines = 1)
                }
                if (!vm.avecEquipe && !vm.chargement) {
                    BoutonContour("Conseiller", vm::conseiller, actif = !vm.envoi, icone = Icons.Outlined.Person)
                }
            }
            Separateur()

            Box(Modifier.weight(1f).fillMaxWidth()) {
                when {
                    vm.chargement && vm.messages.isEmpty() -> CircularProgressIndicator(Modifier.align(Alignment.Center), color = Vivi.Teal700)
                    vm.erreur != null && vm.messages.isEmpty() -> EtatErreur(vm.erreur!!, onReessayer = vm::charger, modifier = Modifier.align(Alignment.Center))
                    else -> LazyColumn(
                        state = liste,
                        modifier = Modifier.fillMaxSize().semantics { liveRegion = LiveRegionMode.Polite },
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        items(vm.messages, key = { it.id }) { BulleAssistance(it) }
                        if (vm.envoi) item(key = "ecrit") { IndicateurEcriture() }
                    }
                }
            }

            // Réponses rapides : une seule ligne qui défile
            val suggestions = vm.suggestions
            if (suggestions.isNotEmpty() && !vm.envoi) {
                LazyRow(
                    Modifier.fillMaxWidth().padding(vertical = 8.dp),
                    contentPadding = PaddingValues(horizontal = 12.dp),
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    items(suggestions) { s ->
                        Box(
                            Modifier.clip(CircleShape).background(Vivi.White).border(1.5.dp, Vivi.Teal700, CircleShape)
                                .clickable { vm.envoyer(s) }.heightIn(min = 40.dp).padding(horizontal = 16.dp, vertical = 10.dp),
                            contentAlignment = Alignment.Center,
                        ) { Text(s, style = MaterialTheme.typography.labelLarge, color = Vivi.Teal700, fontWeight = FontWeight.SemiBold, maxLines = 1) }
                    }
                }
            }

            // Saisie : pièce jointe, champ arrondi et bouton d'envoi rond
            Surface(color = Vivi.White, shadowElevation = 8.dp) {
              Column(Modifier.navigationBarsPadding()) {
                vm.fichier?.let { f ->
                    Row(
                        Modifier.padding(start = 12.dp, end = 12.dp, top = 8.dp).clip(CircleShape).background(Vivi.Teal50)
                            .padding(start = 12.dp, end = 4.dp, top = 4.dp, bottom = 4.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Icon(Icons.Outlined.AttachFile, contentDescription = null, tint = Vivi.Teal700, modifier = Modifier.size(16.dp))
                        Text(f.nom, style = MaterialTheme.typography.labelMedium, color = Vivi.Teal800, fontWeight = FontWeight.SemiBold, maxLines = 1,
                            modifier = Modifier.padding(horizontal = 6.dp).widthIn(max = 240.dp))
                        IconButton(onClick = { vm.fichier = null }, modifier = Modifier.size(28.dp)) {
                            Icon(Icons.Outlined.Close, contentDescription = "Retirer le fichier", tint = Vivi.Teal800, modifier = Modifier.size(16.dp))
                        }
                    }
                }
                Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 8.dp), verticalAlignment = Alignment.Bottom) {
                    IconButton(
                        onClick = { choix.launch(AssistanceViewModel.TYPES) },
                        enabled = !vm.envoi,
                        modifier = Modifier.padding(end = 8.dp).size(50.dp).clip(CircleShape).border(1.5.dp, Vivi.Teal700, CircleShape),
                    ) { Icon(Icons.Outlined.AttachFile, contentDescription = "Joindre un fichier", tint = Vivi.Teal700) }
                    OutlinedTextField(
                        value = texte,
                        onValueChange = { if (it.length <= 2000) texte = it },
                        modifier = Modifier.weight(1f).heightIn(min = 50.dp),
                        placeholder = { Text("Écrivez votre message…") },
                        maxLines = 5,
                        shape = RoundedCornerShape(25.dp),
                        colors = OutlinedTextFieldDefaults.colors(
                            focusedBorderColor = Vivi.Teal700, unfocusedBorderColor = Vivi.Line,
                            unfocusedContainerColor = Vivi.Sand, focusedContainerColor = Vivi.White,
                        ),
                    )
                    val actif = (texte.isNotBlank() || vm.fichier != null) && !vm.envoi
                    IconButton(
                        onClick = { val t = texte; texte = ""; vm.envoyerAvecFichier(context, t) { texte = it } },
                        enabled = actif,
                        modifier = Modifier.padding(start = 8.dp).size(50.dp).clip(CircleShape)
                            .background(if (actif) Vivi.Teal700 else Vivi.Teal700.copy(alpha = .4f)),
                    ) { Icon(Icons.AutoMirrored.Outlined.Send, contentDescription = "Envoyer", tint = Vivi.White) }
                }
              }
            }
        }
    }
}

@Composable
private fun AvatarMessage(equipe: Boolean) {
    Box(
        Modifier.size(28.dp).clip(CircleShape).background(if (equipe) Vivi.Orange50 else Vivi.Teal50)
            .border(1.dp, if (equipe) Vivi.Orange100 else Vivi.Teal100, CircleShape),
        contentAlignment = Alignment.Center,
    ) {
        Icon(if (equipe) Icons.Outlined.Person else Icons.Outlined.SupportAgent, contentDescription = null,
            tint = if (equipe) Vivi.OrangeInk else Vivi.Teal700, modifier = Modifier.size(16.dp))
    }
}

@Composable
private fun BulleAssistance(m: MessageAssistance) {
    val moi = m.auteur == "utilisateur"
    val equipe = m.auteur == "equipe"
    Row(Modifier.fillMaxWidth(), horizontalArrangement = if (moi) Arrangement.End else Arrangement.Start, verticalAlignment = Alignment.Bottom) {
        if (!moi) { AvatarMessage(equipe); Spacer(Modifier.width(8.dp)) }
        Column(Modifier.widthIn(max = 290.dp), horizontalAlignment = if (moi) Alignment.End else Alignment.Start) {
            if (!moi) Text(m.nom, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold,
                color = if (equipe) Vivi.OrangeInk else Vivi.Teal700, modifier = Modifier.padding(start = 4.dp, bottom = 3.dp))
            val forme = RoundedCornerShape(18.dp, 18.dp, if (moi) 6.dp else 18.dp, if (moi) 18.dp else 6.dp)
            if (m.texte.isNotBlank()) Text(
                texteAvecLiens(m.texte, if (moi) Vivi.White else Vivi.Teal700), style = MaterialTheme.typography.bodyMedium, color = if (moi) Vivi.White else Vivi.Body,
                modifier = Modifier.clip(forme).background(if (moi) Vivi.Teal700 else Vivi.White)
                    .then(if (moi) Modifier else Modifier.border(1.dp, if (equipe) Vivi.Orange100 else Vivi.Line, forme))
                    .padding(horizontal = 14.dp, vertical = 10.dp),
            )
            m.fichier?.let { PieceJointe(it, Modifier.padding(top = if (m.texte.isNotBlank()) 4.dp else 0.dp)) }
            m.heure?.let { Text(it, style = MaterialTheme.typography.labelSmall, color = Vivi.Muted, modifier = Modifier.padding(top = 3.dp, start = 6.dp, end = 6.dp)) }
        }
    }
}

/** Fichier joint : vignette pour une image, carte pour un document ; un appui l'ouvre (lien signé). */
@Composable
private fun PieceJointe(f: FichierMessage, modifier: Modifier = Modifier) {
    val context = LocalContext.current
    val forme = RoundedCornerShape(14.dp)
    if (f.image) {
        AsyncImage(
            model = f.url, contentDescription = f.nom, contentScale = ContentScale.Crop,
            modifier = modifier.widthIn(max = 240.dp).hauteurMin(min = 120.dp).clip(forme).border(1.dp, Vivi.Line, forme)
                .clickable { ouvrirLien(context, f.url) },
        )
    } else {
        Row(
            modifier.widthIn(max = 280.dp).clip(forme).background(Vivi.White).border(1.dp, Vivi.Line, forme)
                .clickable { ouvrirLien(context, f.url) }.padding(8.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Box(Modifier.size(38.dp).clip(RoundedCornerShape(10.dp)).background(Vivi.Teal50), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.Description, contentDescription = null, tint = Vivi.Teal700, modifier = Modifier.size(20.dp))
            }
            Column(Modifier.padding(start = 10.dp, end = 6.dp)) {
                Text(f.nom, style = MaterialTheme.typography.labelLarge, color = Vivi.Ink, fontWeight = FontWeight.SemiBold, maxLines = 1)
                Text("${f.tailleLibelle} · ouvrir", style = MaterialTheme.typography.labelSmall, color = Vivi.Muted)
            }
        }
    }
}

/** Adresses web cliquables et courtes : « voir la page » pour le site VIVI, sinon le nom de domaine. */
private fun texteAvecLiens(texte: String, couleur: androidx.compose.ui.graphics.Color): androidx.compose.ui.text.AnnotatedString {
    val style = androidx.compose.ui.text.TextLinkStyles(androidx.compose.ui.text.SpanStyle(
        color = couleur, fontWeight = FontWeight.SemiBold, textDecoration = androidx.compose.ui.text.style.TextDecoration.Underline))
    val siteVivi = runCatching { bj.vivi.app.data.Serveur.api.host }.getOrNull()
    return androidx.compose.ui.text.buildAnnotatedString {
        var debut = 0
        Regex("""https?://[^\s]+""").findAll(texte).forEach { r ->
            val url = r.value.trimEnd('.', ',', ';', ':', '!', '?', ')')
            append(texte.substring(debut, r.range.first))
            val hote = runCatching { android.net.Uri.parse(url).host }.getOrNull().orEmpty()
            withLink(androidx.compose.ui.text.LinkAnnotation.Url(url, style)) {
                append(if (hote == siteVivi) "voir la page" else hote.removePrefix("www.").ifEmpty { url })
            }
            debut = r.range.first + url.length
        }
        append(texte.substring(debut))
    }
}

/** Trois points animés : l'assistance prépare sa réponse. */
@Composable
private fun IndicateurEcriture() {
    val transition = rememberInfiniteTransition(label = "ecriture")
    Row(verticalAlignment = Alignment.Bottom, modifier = Modifier.semantics { contentDescription = "L’assistance écrit" }) {
        AvatarMessage(false)
        Spacer(Modifier.width(8.dp))
        Row(
            Modifier.clip(RoundedCornerShape(18.dp, 18.dp, 18.dp, 6.dp)).background(Vivi.White)
                .border(1.dp, Vivi.Line, RoundedCornerShape(18.dp, 18.dp, 18.dp, 6.dp)).padding(horizontal = 16.dp, vertical = 14.dp),
            horizontalArrangement = Arrangement.spacedBy(5.dp),
        ) {
            repeat(3) { i ->
                val alpha by transition.animateFloat(
                    initialValue = .3f, targetValue = 1f,
                    animationSpec = infiniteRepeatable(tween(500, delayMillis = i * 150), RepeatMode.Reverse), label = "point$i",
                )
                Box(Modifier.size(7.dp).alpha(alpha).clip(CircleShape).background(Vivi.Teal400))
            }
        }
    }
}
