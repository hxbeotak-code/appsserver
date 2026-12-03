
async function sendData(datas,IP) {
    
    try {
       // const response = await fetch('http://localhost:3000/api/data', {
        const response = await fetch('http://' + IP + ':3000/api/data', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json'
          },
         // body: JSON.stringify({ name: nameValue })
          body: JSON.stringify(datas)
        });
    
        if (!response.ok) {
          throw new Error('Network response was not OK');
        }
    
        const result = await response.json();
        // Display the server response
        console.log( `Server says: ${JSON.stringify(result)}`);
      } catch (error) {
        console.error(error);
        console.log('Error sending data to Electron server.');
      }
}