const gameDatas = [
    {
      src: "./assets/images/connectf00.png",
     width: 800,
      height: 600,
      alt: "Connect Four",
      caption: "Connect Four Arcade",
      pisteNumber : 1,
      title: "arcade connect4"
    },
    {
      src: "./assets/images/basket00.jpg",
      width: 800,
      height: 600,
      alt: "Basket Ball",
      caption: "Basket Ball Arcade",
      pisteNumber : 1,
       title: "arcade basket"
    },
    {
        src: "./assets/images/loyinle00.jpg",
        width: 800,
        height: 600,
        alt: "Loyinle",
        caption: "Loyinle Arcade",
        pisteNumber : 1,
         title: "arcade loyinle"
      }
]

        const galleryContainer = document.querySelector('.img-gallery');
        let gameListHTML = "";
        gameDatas.forEach(gData => {
            gameListHTML += `
                    <div class="img-gallery__item">
                    <a href="views/nbplayers.html?gmname=${gData.title}">
                    <figure>
                      <img src=${gData.src} width="800" height="600" alt= ${gData.alt} />
                      <figcaption>${gData.caption}</figcaption>
                    </figure>
                    </a>
                  </div>
            `
        });
galleryContainer.innerHTML = gameListHTML;

