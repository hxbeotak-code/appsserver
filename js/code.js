const formPseudo = document.getElementById('formpseudo');
const pseudoA = document.querySelector('.pseudo1');
const pseudoB = document.querySelector('.pseudo2');
const pseudoC = document.querySelector('.pseudo3');
const pseudoD = document.querySelector('.pseudo4');

var gameDuration = 0 ;
const gametype = sessionStorage.getItem("gametype");
if (gametype != null) {
    gameconfiguration.gamename = gametype;
}


console.log(gameconfiguration);

if (gameconfiguration.playersNB == 1) {
    pseudoB.style.display = "none";
    pseudoC.style.display = "none";
    pseudoD.style.display = "none";
}else if(gameconfiguration.playersNB == 2) {
    pseudoC.style.display = "none";
    pseudoD.style.display = "none";
}else if(gameconfiguration.playersNB == 3) {
    pseudoD.style.display = "none";
}

function getGameDuration() {
    var ele = document.getElementsByName('gtime');

    for (i = 0; i < ele.length; i++) {
        if (ele[i].checked)
            gameDuration = ele[i].value;
    }
}

formPseudo.addEventListener("submit", async (e) => {
    e.preventDefault();
    getGameDuration();

    let pseudos = document.querySelectorAll(".pseudo");
    const gameConfig = {
        pseudo1: pseudos[0].value,
        pseudo2: pseudos[1].value,
        pseudo3: pseudos[2].value,
        pseudo4: pseudos[3].value,
        duration: gameDuration
    }
console.log(gameconfiguration);
console.log(gameConfig);

const selectedMachine = window.AMZ_GAME_REGISTRY && window.AMZ_GAME_REGISTRY.findByTitle(gameconfiguration.gamename);

    if (!selectedMachine) {
        alert("Aucune machine n'est configurée pour ce jeu : " + gameconfiguration.gamename);
        return;
    }

    await sendData(gameConfig, selectedMachine.ip);
});