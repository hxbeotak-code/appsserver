var gameconfiguration = {
    gamename: "",
    playersNB: 1,
    player1: "",
    player2: "",
    player3: "",
    player4: "",
    gametime: 0,
}

const queryString = window.location.search;
const urlParams = new URLSearchParams(queryString);
if (urlParams.has('gmname')) {
    const gamename = urlParams.get('gmname');
    sessionStorage.clear();
    sessionStorage.setItem("gametype", gamename);
} else if (urlParams.has('nbplayers')) {
    gameconfiguration.playersNB = urlParams.get('nbplayers');
}

console.log(gameconfiguration);
