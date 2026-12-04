/**
 * AMZ GAME REGISTRY
 * This file is the single configuration point for the machines displayed by
 * the portal and the IP addresses receiving game configuration data.
 * Keep an identical copy on every XAMPP machine hosting /appsserver.
 *
 * To add a machine, add one object with a unique id, existing game title,
 * machine IP, image path and application path.
 */
window.AMZ_GAME_REGISTRY = [
  {
    id: "connect4",
    title: "arcade connect4",
    name: "ARCADE CONNECT 4",
    description: "Jeu de puissance 4 interactif",
    ip: "192.168.1.200",
    appPath: "/appsserver/",
    image: "assets/images/connectf00.png",
    alt: "Arcade Connect 4"
  },
  {
    id: "basket",
    title: "arcade basket",
    name: "ARCADE BASKET",
    description: "Jeu d'adresse et de basketball",
    ip: "192.168.1.202",
    appPath: "/appsserver/",
    image: "assets/images/basket00.jpg",
    alt: "Arcade Basket"
  },
  {
    id: "loyinle",
    title: "arcade loyinle",
    name: "ARCADE LOYINLE",
    description: "Jeu arcade Loyinle",
    ip: "192.168.1.205",
    appPath: "/appsserver/",
    image: "assets/images/loyinle00.jpg",
    alt: "Arcade Loyinle"
  }
];

window.AMZ_GAME_REGISTRY.findById = function (id) {
  return window.AMZ_GAME_REGISTRY.find(function (game) {
    return game.id === id;
  });
};

window.AMZ_GAME_REGISTRY.findByTitle = function (title) {
  return window.AMZ_GAME_REGISTRY.find(function (game) {
    return game.title === title;
  });
};
